<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Networks a published entry goes to (spec: publishing-channels, ADR-0010).
// Each network is a small adapter: post an entry, delete a post. Table
// channel_posts records every post; its row is written before the network is
// called, and the network gets an Idempotency-Key, so nothing is posted twice.

declare(strict_types=1);

/** The networks, in the order of the Kanäle page. */
const CHANNELS = ['pixelfed'];
/** A post that still fails after this long is reported to the owner. */
const CHANNEL_WARN_AFTER = 3600;

final class ChannelError extends RuntimeException
{
}

/** True when the network has an account connected. */
function channel_connected(string $channel): bool
{
    return $channel === 'pixelfed' && setting('pixelfed_server') !== '' && setting('pixelfed_token') !== '';
}

/**
 * True when entries go to the network: switched on, connected, and the
 * website has an https address to link to. $site defaults to the deploy configuration.
 */
function channel_enabled(string $channel, ?string $site = null): bool
{
    $site ??= (string)config('site_url', '');
    return in_array($channel, CHANNELS, true) && setting($channel . '_enabled', '0') === '1' && channel_connected($channel)
        && preg_match('~^https://[a-z0-9.-]+(:\d+)?/?$~iD', $site) === 1;
}

function channel_post(int $entryId, string $channel): ?array
{
    $st = db()->prepare('SELECT * FROM channel_posts WHERE entry_id = ? AND channel = ?');
    $st->execute([$entryId, $channel]);
    return $st->fetch() ?: null;
}

/** @return list<array> the posts of an entry that are, or may be, on a network */
function live_channel_posts(int $entryId): array
{
    $st = db()->prepare("SELECT * FROM channel_posts WHERE entry_id = ? AND state IN ('waiting', 'posted', 'failed')");
    $st->execute([$entryId]);
    return array_values(array_filter($st->fetchAll(), static fn($p) => $p['state'] === 'posted' || $p['remote_id'] !== ''));
}

/** After an entry was published by the queue: one post per switched-on network, made now. */
function hand_to_channels(int $entryId, DateTimeImmutable $now): void
{
    foreach (CHANNELS as $channel) {
        if (channel_enabled($channel)) {
            db()->prepare('INSERT IGNORE INTO channel_posts (entry_id, channel, idempotency_key, created_at) VALUES (?, ?, ?, ?)')
                ->execute([$entryId, $channel, bin2hex(random_bytes(16)), $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);
        }
    }
    process_channel_posts($now);
}

/**
 * The step of the cron job (and of a take-down): posts that wait are tried
 * until midnight of their day, then given up; posts marked for deletion are
 * deleted. The owner is told once when a post still fails after an hour.
 */
function process_channel_posts(DateTimeImmutable $now): void
{
    $zone = new DateTimeZone(QUEUE_ZONE);
    foreach (db()->query("SELECT * FROM channel_posts WHERE state IN ('waiting', 'delete') ORDER BY id")->fetchAll() as $post) {
        $created = new DateTimeImmutable($post['created_at'], new DateTimeZone('UTC'));
        if ($post['state'] === 'delete') {
            channel_try($post, static fn() => channel_adapter($post['channel'])['delete']($post['remote_id']),
                static fn() => db()->prepare("UPDATE channel_posts SET state = 'deleted', deleted_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$post['id']]));
            continue;
        }
        if ($created->setTimezone($zone)->format('Y-m-d') !== $now->setTimezone($zone)->format('Y-m-d')) {
            db()->prepare("UPDATE channel_posts SET state = 'failed' WHERE id = ?")->execute([$post['id']]);
            channel_warn($post, $created);
            continue;
        }
        $ok = channel_try($post, static fn() => channel_adapter($post['channel'])['post']($post), static function (array $result) use ($post): void {
            db()->prepare("UPDATE channel_posts SET state = 'posted', remote_id = ?, url = ?, posted_at = UTC_TIMESTAMP(), last_error = '' WHERE id = ?")
                ->execute([$result['id'], $result['url'], $post['id']]);
        });
        if (!$ok && $now->getTimestamp() - $created->getTimestamp() >= CHANNEL_WARN_AFTER) {
            channel_warn($post, $created);
        }
    }
}

/** Runs one call to a network; records a failure. Returns whether it worked. */
function channel_try(array $post, callable $call, callable $done): bool
{
    try {
        $done($call());
        return true;
    } catch (ChannelError $e) {
        db()->prepare('UPDATE channel_posts SET tries = tries + 1, last_error = ? WHERE id = ?')->execute([mb_substr($e->getMessage(), 0, 500), $post['id']]);
        app_log('Channel ' . $post['channel'] . ' entry ' . $post['entry_id'] . ': ' . $e->getMessage());
        return false;
    }
}

/** Tells the owner once that a post did not go out. */
function channel_warn(array $post, DateTimeImmutable $created): void
{
    $st = db()->prepare('UPDATE channel_posts SET warned = 1 WHERE id = ? AND warned = 0');
    $st->execute([$post['id']]);
    if ($st->rowCount() === 0) {
        return;
    }
    $entry = find_entry((int)$post['entry_id']);
    $email = (string)db()->query('SELECT email FROM users ORDER BY id LIMIT 1')->fetchColumn();
    if ($email !== '' && $entry !== null) {
        $vars = ['n' => $entry['public_no'], 'channel' => 'Pixelfed', 'error' => (string)(channel_post((int)$post['entry_id'], $post['channel'])['last_error'] ?? '')];
        send_mail($email, t('channel_mail_subject', $vars), t('channel_mail_body', $vars));
    }
}

/** @return array{post: callable(array): array{id: string, url: string}, delete: callable(string): void} */
function channel_adapter(string $channel): array
{
    return match ($channel) {
        'pixelfed' => ['post' => pixelfed_post(...), 'delete' => pixelfed_delete(...)],
        default => throw new ChannelError("Unknown channel $channel"),
    };
}

/**
 * Posts an entry to Pixelfed through the Mastodon-compatible API: each image
 * with its description, then the post with the caption.
 * @throws ChannelError
 */
function pixelfed_post(array $post): array
{
    $entry = find_entry((int)$post['entry_id']) ?? throw new ChannelError('Entry gone');
    $ids = entry_posters((int)$entry['id'], true) ?: throw new ChannelError('Nothing public');
    $media = [];
    foreach (post_images($ids) as $image) {
        $file = poster_file($image['poster'], 'web_l') ?? poster_file($image['poster'], 'large') ?? throw new ChannelError('No image');
        $answer = pixelfed_request('POST', '/api/v2/media', ['file' => new CURLFile(storage_path($file['storage_key']), 'image/jpeg', 'poster.jpg'),
            'description' => $image['description']]);
        $media[] = (string)($answer['id'] ?? throw new ChannelError('No media id'));
    }
    $fields = ['status' => social_caption($ids, caption_link((int)$entry['public_no'])), 'visibility' => 'public'];
    foreach ($media as $i => $id) {
        $fields["media_ids[$i]"] = $id;
    }
    $answer = pixelfed_request('POST', '/api/v1/statuses', $fields, ['Idempotency-Key: ' . $post['idempotency_key']]);
    return ['id' => (string)($answer['id'] ?? throw new ChannelError('No post id')), 'url' => (string)($answer['url'] ?? '')];
}

/** @throws ChannelError */
function pixelfed_delete(string $remoteId): void
{
    if ($remoteId === '') {
        return;
    }
    try {
        pixelfed_request('DELETE', '/api/v1/statuses/' . rawurlencode($remoteId));
    } catch (ChannelError $e) {
        // Deleted already, by hand on Pixelfed.
        if ($e->getCode() !== 404) {
            throw $e;
        }
    }
}

// Connecting the Pixelfed account (spec: publishing-channels, "Connect the account"):
// the app registers itself at the server, the owner allows it there, and the
// server sends them back with a code that is exchanged for the access token.
// The app never sees the password.

/** Scopes the app asks for: post and delete, read the account's name (and later its likes). */
const PIXELFED_SCOPES = 'read write';
/** The access is renewed when it has less than this left (a Pixelfed token lasts about a year). */
const PIXELFED_REFRESH_AHEAD = 30 * 86400;

/** "https://host" from what the owner typed, or null. Plain http only for a test server on this machine. */
function pixelfed_server_address(string $input): ?string
{
    $server = strtolower(rtrim(trim($input), '/'));
    if (preg_match('~^[a-z0-9-]+(\.[a-z0-9-]+)+$~D', $server)) {
        $server = 'https://' . $server;
    }
    return preg_match('~^(https://[a-z0-9-]+(\.[a-z0-9-]+)+|http://127\.0\.0\.1)(:\d+)?$~D', $server) ? $server : null;
}

/**
 * Registers the app at the server and returns the address of its consent page.
 * @throws ChannelError
 */
function pixelfed_start_connection(string $server, string $callback, string $website): string
{
    $app = pixelfed_request('POST', '/api/v1/apps', ['client_name' => 'geileplakate', 'redirect_uris' => $callback,
        'scopes' => PIXELFED_SCOPES, 'website' => $website], server: $server, token: '');
    $pending = ['server' => $server, 'client_id' => (string)($app['client_id'] ?? ''), 'client_secret' => (string)($app['client_secret'] ?? ''),
        'callback' => $callback, 'state' => bin2hex(random_bytes(16))];
    if ($pending['client_id'] === '' || $pending['client_secret'] === '') {
        throw new ChannelError('No app credentials');
    }
    save_setting('pixelfed_pending', json_encode($pending));
    return $server . '/oauth/authorize?' . http_build_query(['response_type' => 'code', 'client_id' => $pending['client_id'],
        'redirect_uri' => $callback, 'scope' => PIXELFED_SCOPES, 'state' => $pending['state']]);
}

/**
 * The owner came back from the consent page with a code.
 * @throws ChannelError when the answer does not belong to the request or the server refuses
 */
function pixelfed_finish_connection(string $state, string $code): void
{
    $pending = json_decode(setting('pixelfed_pending'), true);
    if (!is_array($pending) || $state === '' || !hash_equals($pending['state'], $state)) {
        throw new ChannelError('Unknown request');
    }
    save_setting('pixelfed_pending', '');
    if ($code === '') {
        throw new ChannelError('Not allowed');
    }
    $token = pixelfed_token_request($pending['server'], ['grant_type' => 'authorization_code', 'code' => $code,
        'client_id' => $pending['client_id'], 'client_secret' => $pending['client_secret'], 'redirect_uri' => $pending['callback'],
        'scope' => PIXELFED_SCOPES]);
    $account = pixelfed_request('GET', '/api/v1/accounts/verify_credentials', server: $pending['server'], token: $token['access_token']);
    save_setting('pixelfed_server', $pending['server']);
    save_setting('pixelfed_client_id', $pending['client_id']);
    save_setting('pixelfed_client_secret', $pending['client_secret']);
    save_setting('pixelfed_account', (string)($account['username'] ?? ''));
    pixelfed_save_token($token, new DateTimeImmutable());
}

/** @return array{access_token: string} @throws ChannelError */
function pixelfed_token_request(string $server, array $fields): array
{
    $token = pixelfed_request('POST', '/oauth/token', $fields, server: $server, token: '');
    if ((string)($token['access_token'] ?? '') === '') {
        throw new ChannelError('No access token');
    }
    return $token;
}

function pixelfed_save_token(array $token, DateTimeImmutable $now): void
{
    save_setting('pixelfed_token', (string)$token['access_token']);
    save_setting('pixelfed_refresh_token', (string)($token['refresh_token'] ?? ''));
    $lifetime = (int)($token['expires_in'] ?? 0);
    save_setting('pixelfed_token_expires', $lifetime > 0 ? (string)($now->getTimestamp() + $lifetime) : '');
}

/** The step of the cron job: renews the access before it runs out. */
function pixelfed_refresh_if_due(DateTimeImmutable $now): void
{
    $expires = (int)setting('pixelfed_token_expires');
    if (!channel_connected('pixelfed') || setting('pixelfed_refresh_token') === '' || $expires === 0
        || $expires - $now->getTimestamp() > PIXELFED_REFRESH_AHEAD) {
        return;
    }
    try {
        pixelfed_save_token(pixelfed_token_request(setting('pixelfed_server'), ['grant_type' => 'refresh_token',
            'refresh_token' => setting('pixelfed_refresh_token'), 'client_id' => setting('pixelfed_client_id'),
            'client_secret' => setting('pixelfed_client_secret'), 'scope' => PIXELFED_SCOPES]), $now);
    } catch (ChannelError $e) {
        app_log('Channel pixelfed: access not renewed: ' . $e->getMessage());
    }
}

/** Forgets the access and switches the network off. */
function pixelfed_disconnect(): void
{
    foreach (['server', 'token', 'refresh_token', 'token_expires', 'client_id', 'client_secret', 'account', 'pending'] as $name) {
        save_setting('pixelfed_' . $name, '');
    }
    save_setting('pixelfed_enabled', '0');
}

/**
 * One request to the connected Pixelfed server; the answer as an array.
 * @throws ChannelError with the HTTP status as code
 */
function pixelfed_request(string $method, string $path, array $fields = [], array $headers = [], ?string $server = null, ?string $token = null): array
{
    $token ??= setting('pixelfed_token');
    if ($token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    $ch = curl_init(rtrim($server ?? setting('pixelfed_server'), '/') . $path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => ['Accept: application/json', ...$headers],
        CURLOPT_USERAGENT => 'geileplakate',
    ]);
    if ($fields) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
    }
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($body === false) {
        throw new ChannelError('Pixelfed did not answer: ' . curl_error($ch));
    }
    if ($status < 200 || $status >= 300) {
        throw new ChannelError("Pixelfed answered $status", $status);
    }
    $answer = json_decode((string)$body, true);
    return is_array($answer) ? $answer : [];
}

/**
 * Takes an entry's posts down as well: they are marked and deleted now, or by
 * the cron job when the network does not answer.
 */
function take_down_channel_posts(int $entryId): void
{
    // A post that has not gone out yet must not go out later either.
    db()->prepare("UPDATE channel_posts SET state = 'delete' WHERE entry_id = ? AND state IN ('waiting', 'posted', 'failed')")->execute([$entryId]);
    process_channel_posts(new DateTimeImmutable());
}
