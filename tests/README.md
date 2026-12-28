# Automatic tests

New behaviour is built test-first (ADR-0015): turn the spec scenario into a test, see it fail, then
write the code. The tests run on every pull request and again before every deploy.

## Where a test goes

| Folder | For | Base class |
| --- | --- | --- |
| `Unit/` | Logic without database or pages | PHPUnit's `TestCase` |
| `Database/` | Functions that read or write the database | `Support\DatabaseTestCase` |
| `Web/` | Pages and requests, as a visitor or the signed-in owner | `Support\WebTestCase` |
| `Browser/` | What `public/assets/*.js` does, in a real Chrome; few, because they are slower | `Support\BrowserTestCase` |

Use the simplest one that can show the scenario. Name the class after the spec, and put the scenario
name and its expected result in `#[TestDox('Scenario name: result')]`, so a test run reads like the spec.

Every database and web test starts from a fresh install: vocabulary and places loaded, no posters, no
owner. No test calls the AI service.

## Running them

Needs PHP 8.3 or newer, Composer, MariaDB, and for `Browser/` Chrome with ChromeDriver of the same
version (`CHROMEDRIVER` and `CHROME_BINARY` name them if they are not found by themselves). Once:

```sql
CREATE DATABASE geileplakate_test;
CREATE USER 'gp_test'@'%' IDENTIFIED BY 'gp_test';
GRANT ALL ON geileplakate_test.* TO 'gp_test'@'%';
```

Then:

```sh
composer install
composer test                               # everything
vendor/bin/phpunit --testsuite unit         # one folder
vendor/bin/phpunit --filter testSameFileAgain
```

The tests **empty the database** they use, and refuse one whose name does not end in `_test`. Set
`TEST_DB_HOST`, `TEST_DB_NAME`, `TEST_DB_USER` and `TEST_DB_PASS` to use another one.
