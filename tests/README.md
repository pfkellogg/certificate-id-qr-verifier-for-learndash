# Certificate store tests

Run on a LearnDash test site (they make test users, a group and certificates; course 6 must have certificate template 7).

1. `wp eval-file tests/store-seed.php` – a learner, a group leader and another learner in a group with course 6.
2. `wp eval-file tests/store-test.php` – earned → saved (one-time key) → emailed; the key's rules; who may open files; the learners' page; privacy export; queries.
3. `wp eval-file tests/store-cookies.php <dir>/cookies.json`, then `STORE_TEST_DIR=<dir> node tests/store-ui.mjs` – the settings tab, the Certificate Store page (pictures made in the browser), sharing on the verify page, the group leader's tab, a certificate saved by opening it. Needs puppeteer-core and Chrome; screenshots go to `<dir>`. Run from a path without spaces.

The email checks need mail to be caught (a mail catcher, or a `pre_wp_mail` filter that returns true).
