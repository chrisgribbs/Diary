=== WellWrite ===
Contributors: chrisgribble
Requires at least: 5.9
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.6.1
License: MIT

A Bible reader, a library of free commentaries, and AI-written studies drawn only from that library, for logged-in students.

== Description ==

Add [wellwrite] to a page or a LearnDash lesson. Students read the Bible (World English Bible and King James Version built in), see what the commentaries say on the verses they choose, and can ask for a study written by AI from those commentaries alone, with every source listed and checkable.

Set it up in the WellWrite panel of the dashboard: install the library, connect to OpenRouter (log in and authorise; no key to paste), choose who may use it, and set each student's daily allowance and the site's monthly budget.

What is sent to the AI service (OpenRouter): the passage in the World English Bible, extracts from the library, and a student's follow-up question. Never a name or an email address.

== Credits ==

Bible text: World English Bible and King James Version (public domain). Library: public-domain works, each credited where it is shown, and Tyndale Open Study Notes and Tyndale Open Bible Dictionary (CC BY-SA 4.0).

== Changelog ==

= 0.6.1 =
* Coming back to the page on My studies or AI search no longer shows an empty panel.

= 0.6.0 =
* Commentaries: what is written on your verses comes first, and anything about the wider chapter is listed separately under its own heading.
* Misread references in the scanned books are put right (for example, F. B. Meyer on John 10:19–30 was shown as 10:19–80), and long chapters are now matched to the verses each part discusses. This happens by itself when the plugin updates; the library doesn’t need to be installed again.
* Scanned books: words split at the end of a line are joined, and a note says a few words may have been misread.
* A reference that isn’t in the Bible is refused with the number of verses in the chapter. A passage that runs into the next chapter says so, with a button to go on.
* A Bible version that is built in is no longer offered twice, and the list shows each version’s full name.
* Clearer privacy wording: what is recorded and who can read it. “Delete” is now “Remove from my list”, because the record is kept.
* A short “How to use WellWrite” guide, including how to cite a source and how to treat what AI writes.

= 0.5.0 =
* Student records: everything each logged-in student reads, searches for, asks and writes is recorded with the date and time. View it by student, action, course and date in the new Student records tab, open any study in full, and download it as a spreadsheet.
* A study a student removes from their list is hidden from them but kept in the records.
* While the AI works you see each step, what it is searching for, the list of extracts it is reading and how long it has been.
* A study carries on if you leave the page, and is there when you come back. The page also reopens at the passage, tab and study you were on.

= 0.4.0 =
* Now called WellWrite, in the dashboard menu and everywhere students see it. The shortcode is [wellwrite]; pages using [wellwrite_bible_study] keep working.
* Study and the other options are always in view: on a narrow page or in a pop-up, Bible, Commentaries, Study, AI search and My studies are tabs across the top, and choosing verses shows Study and Commentaries buttons.
* AI search: ask a question or name a topic, and the AI answers from what the library says about it, with its sources.
* More Bible versions is now step 5 in the panel, and popular versions are ticked for you once your API.Bible key is in.

= 0.3.0 =
* Updates from inside WordPress: new versions show on the Plugins and Updates pages, with a "Check for updates now" button and automatic updates if you want them.
* The Bible Study panel is laid out as four numbered steps, shown on every tab with what is done and what is next.
* "Create a Bible Study page for me" button.

= 0.2.0 =
* Bible Study has its own panel in the dashboard menu.
* OpenRouter is connected by logging in and pressing Authorize; no key to paste.

= 0.1.0 =
* First version: Bible reader, commentaries, AI studies from the library only, follow-up questions, saved studies.
