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

/**
 * One request to the connected Pixelfed server; the answer as an array.
 * @throws ChannelError with the HTTP status as code
 */
function pixelfed_request(string $method, string $path, array $fields = [], array $headers = []): array
{
    $ch = curl_init(rtrim(setting('pixelfed_server'), '/') . $path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . setting('pixelfed_token'), 'Accept: application/json', ...$headers],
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
