# WellWrite for WordPress

The Bible study part of WellWrite as a WordPress plugin, for logged-in students (works with LearnDash). No journal.

- **Reader:** World English Bible and King James Version built in; more versions from API.Bible with the site's own key.
- **Commentaries:** the same library packs the app downloads (release `library-v1`), loaded into the site. Students read what each work says on the verses they choose, and can search the library.
- **AI studies:** written through the site's OpenRouter key from several commentaries together, and only from them. The checks from `src/study/verify.js` run on every study, plus one more: history or word-study paragraphs with no source are flagged.
- **Limits:** each student has a daily allowance; the site has a monthly budget.

## Build

    node wordpress-plugin/build.js

writes the plugin's data from the app's own files (`bible/*.json`, `src/bible.js`, `src/readings/classics.json`) and zips it as `wordpress-plugin/dist/wellwrite-bible-study.zip`. Upload that at Plugins → Add New → Upload Plugin, then open the Bible Study panel in the dashboard menu. OpenRouter is connected there by signing in and authorising (OAuth with PKCE); `WWBS_OPENROUTER_KEY` in wp-config.php or a pasted key still work.

## Keeping it in step with the app

The PHP in `wellwrite-bible-study/includes` is a port of `src/study/*.js`. When the app's retrieval or checks change, change the port too and run the comparison in `tests/`:

    WWBS_PACKS=/path/to/unpacked/packs node wordpress-plugin/tests/parity.js '[["John 15:1-8","teaching","standard"]]'
    wp eval-file wordpress-plugin/tests/parity.php '[["John 15:1-8","teaching","standard"]]'

Both print the sources chosen for each passage; the lists must match. `tests/mock-or.js` is a pretend OpenRouter that writes a study breaking every rule, to see the checks catch it (point the site at it with `define( 'WWBS_OPENROUTER_BASE', 'http://127.0.0.1:8898' );`).

**AI search** (0.4.0): a question or topic with no passage. The AI first suggests where in the Bible to look (its only use of its own knowledge; every reference is checked to exist), the library supplies what is said on those passages plus keyword matches, and the answer is written from those extracts alone.

**Corrected references** (0.6.0): `corrections.json` puts right misread references in the library packs and ties long chapters to the verses each part discusses. It is made by `node scripts/library/corrections.js <unpacked packs> wordpress-plugin/corrections.json` and applied after each pack loads and after an update. The app reads the same packs without it, so the two lists of sources can now differ. `tests/commentary.php` checks it.

Not in the plugin yet: search by meaning (embeddings), bookmarks, audio.

## Releasing a new version

Sites update from inside WordPress (`includes/class-wwbs-updater.php`): they read `update.json` beside the zip on the prerelease `wp-plugin`. To release:

1. Bump the version in three places, which `build.js` checks agree: the `Version:` header and `WWBS_VERSION` in `wellwrite-bible-study.php`, and `Stable tag:` in `readme.txt`.
2. Add the version's notes at the top of `== Changelog ==` in `readme.txt` (they are what site owners see under "what's new").
3. Merge to main. The workflow uploads the zip, then `update.json`; sites see the new version at their next check.
