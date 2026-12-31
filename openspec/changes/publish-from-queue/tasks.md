# Tasks

Every task that changes behaviour starts with failing tests for the scenarios it names (ADR-0015).
Each group is one small pull request.

## 1. Queue and dates

- [x] 1.1 Migration `012_queue.sql` with `queue_choices` (first numbered 010, renamed because 010 was taken); `MigrationTest` checks that it can run again after stopping halfway
- [x] 1.2 Tests first for "Poster finished", "Series not finished", "Series finished", "Published by hand", "Taken down", "Newest photo first", "Dates", "Move to the top", "Put on a date", "Two on one date", "Take out and put back" and "Other dates"; then `queue_schedule()`, `upcoming_slots()` and the choices
- [x] 1.3 Web tests first for the page "Geplant": entries with dates, the buttons, "Herausgenommen", and the line about the switch; then the page and the menu entry
- [x] 1.3a Web tests first for "Other dates" on the Kanäle page; then the page with the switch for automatic publishing and the dates (the rest of the page follows in group 5)
- [x] 1.4 Tests first for "Date has come", "Run twice", "Switch off", "Timer missed the date" and "Entry cannot be published"; then `run_queue()` in the cron job
- [x] 1.5 ADR-0007 updated: the queue's rules as built

## 2. Drag to reorder

- [x] 2.1 Browser tests first for "Drag down" and a finger drag; then `planned.js`
- [ ] 2.2 Manual check by the owner: "Finger on a phone" on the iPhone

## 3. Caption

- [x] 3.1 Tests first for every scenario of "Caption from checked fields", "Caption of a series", "Hashtags from the fixed table" and "Limits of the network"; then `social_caption()` and `post_hashtags()`
- [x] 3.2 Web test first that "Geplant" shows the caption of each entry; then the fold
- [ ] 3.3 Manual check by the owner: the captions of ten real posters read well

## 4. Emails

- [x] 4.1 Tests first for "Two left" and "Empty", and that a repeated run sends nothing new; then the emails (built with group 1, they share the cron step)

## 5. Channels

- [x] 5.1 Web tests first for "Not connected" and "Website address missing"; then the Pixelfed row and the address on the Kanäle page
- [x] 5.2 Tests first, against a fake Pixelfed server, for "Pixelfed on", "Network does not answer" and "Pixelfed off", and that a repeated run posts once; then the adapter and `channel_posts`
- [x] 5.3 Tests first for "Take down a posted poster" and "Network unreachable while taking down"; then the confirmation and deleting
- [x] 5.4 ADR-0010 updated

## Later, own change

- Connect the Pixelfed account (OAuth), first post together with the owner, check that it is public.
- Likes, boosts and replies two days after each post.
- Mentions of designers with a Fediverse profile; editing the post when a credit is added later.

## 6. Connect the account

- [x] 6.1 "Pixelfed verbinden" and "Konto trennen" on the Kanäle page, renewal by the cron job; tests against the stand-in server
- [ ] 6.2 Connect the real account (owner), then send the first post together
