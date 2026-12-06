'use strict';
// What's new: every version of WellWrite, newest first. Shown in Settings → What's new, and written out to
// CHANGELOG.md by `npm run changelog`. Add the new version here whenever package.json's version changes
// (test/changelog.test.js checks this).
// Each version: { v, date (YYYY-MM-DD, Brisbane time), title, new: [], improved: [], fixed: [] }.
const WELLWRITE_CHANGELOG = [
  {
    v: '1.39.4', date: '2026-12-06', title: 'Export to Word from the typed copy',
    new: [
      'The check screen (after Type it out) now has Export to Word: it adds the typed copy below your handwriting and saves the note as a Word document in one go.',
      'On a phone, the check screen’s buttons sit neatly in two rows: Cancel, Read again and Copy, then Export to Word and Add below the handwriting.',
      'Arrows you draw in your notes now come out as proper arrows (→) instead of “->”.',
    ],
  },
  {
    v: '1.39.3', date: '2026-12-06', title: 'Type it out, wherever you open a note',
    fixed: [
      'A handwritten note opened from the sidebar, a search or a link, or brought in by sync from another device, showed “Start your note” at the bottom with no Type it out button, as if it were empty. The bar now always reflects what’s in the note, so Type it out is there for any handwriting that hasn’t been typed out yet.',
    ],
  },
  {
    v: '1.39.2', date: '2026-12-06', title: 'Copy text and Export to Word, on every note',
    new: [
      'Every note and entry now has Copy text and Export to Word buttons just under the title, beside the category and tags, on the phone, tablet and computer. No more hunting in menus.',
      'Copy text copies the typed version (headings, points and paragraphs, without the handwriting picture), ready to paste into an email, a message or Word. Pasted into Word or an email, the bullet points and headings stay.',
      'If the handwriting hasn’t been typed out yet, Copy text offers to type it out first.',
      'The check screen (after Type it out) has a Copy button too, so you can copy the typed notes straight away.',
    ],
  },
  {
    v: '1.39.1', date: '2026-12-06', title: 'Notes that look like notes',
    new: [
      'Journal: a handwritten note’s card now shows your handwriting the full width of the card, from the top, instead of a tiny picture in the corner.',
      'Type it out is now on the note’s bar too (beside Type and Write by hand), so you can turn a handwritten note into typed notes without opening the writing pad.',
      'Once a note is typed out, its card shows the typed notes laid out as you wrote them: headings, points and questions, each on its own line.',
      'Export to Word now types out your handwriting first. If a note’s handwriting hasn’t been typed out, Export to Word offers to do it (you check the words), then saves the typed notes. Before, choosing “Typed text only” gave an empty document.',
      'Typing out keeps notes as notes: points you started with an arrow, star or dash become a tidy bulleted list, and points that ran onto a second line are joined back up.',
    ],
  },
  {
    v: '1.39.0', date: '2026-12-06', title: 'Turn your handwriting into typed text, and export to Word',
    new: [
      'Write by hand: a new Type it out button on the writing pad. AI reads your handwriting and adds a typed copy just below it, lightly tidied (spelling, punctuation and paragraphs) but in your own words. Your handwriting stays as it is.',
      'Made for hard-to-read handwriting: the AI uses the sense of the sentence and your journal’s context (prayers, Bible references, the people you write about) to work out difficult words. Any word it isn’t sure of is highlighted for you to check against your writing before anything goes in. Tap a highlighted word to fix it.',
      'It learns your words: names and words you correct are remembered and sent with later pages, so it gets better at reading you. You can add your own in Settings → Bible study → Your words.',
      'Export to Word: any entry or note can now be saved as a Word document (.docx), with its title, date, formatting, lists and the typed copy of your handwriting. If it has handwriting or photos, choose whether they go in as pictures or you keep just the typed text. It’s at the bottom of the entry on a computer, and in the ⋯ menu on a phone or tablet.',
      'It uses your OpenRouter key (the one Bible study uses) and Google’s Gemini Flash, the most economical model that reads messy handwriting well: well under 1¢ a page. If a page is too hard for it, choose Claude Sonnet 5.5 in Settings → Bible study. Only the page of handwriting is sent, as plain black ink, and only to hosts that keep nothing.',
    ],
    fixed: [
      'Sync: Journal notes written on one device were missing from the Journal on another, if that device was still on an older WellWrite (before 1.38) when they arrived. The older app didn’t know about notes, so it filed them in the Diary, and they stayed there after updating. The first sync after this update finds them and puts them back in the Journal.',
    ],
  },
  {
    v: '1.38.6', date: '2026-12-05', title: 'Journal notes from earlier days are easy to find',
    fixed: [
      'Journal: notes no longer seem to go missing. The Journal now lists your recent notes from earlier days under today’s (under “Earlier”, by day), so yesterday’s notes are there without going back a day. Tap a day’s name to see just that day.',
      'Journal: if WellWrite was left open overnight (a tablet often is), the Journal stayed on yesterday, and new notes were filed under yesterday’s date. It now always follows today, and the Journal tab always opens on today.',
    ],
  },
  {
    v: '1.38.5', date: '2026-12-04', title: 'Type and Write by hand stay at the bottom',
    improved: [
      'The Type / Write by hand bar now stays at the bottom of the screen, just above the tabs on a phone or tablet, like a toolbar. Your writing fills the page from the top down, and the bar is always in reach however long the entry gets. It steps aside while the keyboard is up.',
    ],
  },
  {
    v: '1.38.4', date: '2026-12-04', title: 'A real rubber, and the pad keeps the pen',
    new: [
      'Write by hand: the rubber now rubs out only what you rub over, like a real one, so you can fix a letter or a word without losing the rest of the line. A faint circle shows where it’s rubbing. Choose the rubber on the toolbar (with your pen), or just hold your pen’s side button while you rub. Undo brings back anything you rubbed out.',
    ],
    fixed: [
      'Android tablets: Android’s pen-to-text (blue ink, then a bar with undo, space and a settings gear) could still take the pen over after a while. While the writing pad is open, WellWrite now offers Android no text box at all to write into, and everything behind the pad is locked, so the pen stays with the pad however long you write.',
    ],
  },
  {
    v: '1.38.3', date: '2026-12-04', title: 'Android’s pen-to-text no longer takes over the writing pad',
    fixed: [
      'Write by hand on an Android tablet: after a few words the ink turned blue, a bar with undo, space and a settings gear appeared at the bottom, and the writing vanished. That was Android’s own handwriting-to-text taking the pen away from WellWrite, because the note’s text box still had the keyboard behind the pad. Now, while the writing pad is open, Android’s pen-to-text is switched off for WellWrite and no text box has the keyboard, so every stroke is yours, in the colour you chose. It comes back on when you close the pad.',
    ],
  },
  {
    v: '1.38.2', date: '2026-12-04', title: 'Rest your hand on the screen while you write',
    fixed: [
      'Palm rejection: when you write with a pen, your hand resting on the screen is ignored. While the pen is on or near the screen (and for a moment after), touches don’t draw, don’t slide the page away, and don’t press buttons; a touch the size of a palm is always ignored. A fingertip still scrolls once the pen is away.',
      'The ink colour no longer changes by itself mid-sentence: that was a hand brushing the colour buttons. With a pen, the colour, size, eraser and Clear buttons now only respond to the pen (or a mouse).',
      'Just after you finish writing, a hand landing on the page can’t open Settings, change tabs or press anything else in WellWrite.',
    ],
  },
  {
    v: '1.38.1', date: '2026-12-04', title: 'Handwriting stays put, and black is black',
    fixed: [
      'Write by hand: your writing no longer seems to disappear. After a line near the bottom of the screen the page used to jump up nearly half a screen; now it only moves when you reach the very bottom edge, and then just three lines, gently.',
      'Write by hand: a pen stroke Windows interrupts part-way (press-and-hold, a flick, the pen lifting at the screen’s edge) is now kept, instead of vanishing.',
      'Write by hand: black ink is now a true black. It was a very dark navy that looked blue on a tablet (and bluer in dark mode). Handwriting you’ve already done shows in the new black too.',
    ],
  },
  {
    v: '1.38.0', date: '2026-12-04', title: 'A Journal for notes, beside your Diary',
    new: [
      'Journal: a new tab for today’s notes. Write as many as you like, each in its own category (Prayer, Work, Family…), typed or by hand, or both. Pick the category, then press Type or Write by hand. Tap a category to see only those notes, and use the arrows to look back at other days. Notes are encrypted, synced and searchable like everything else.',
      'Diary: the tab that was called Journal is now the Diary, a page for each day, and works just as before. Journal notes stay out of its way (Today and swiping go to Diary pages only), and show as “Journal” in the sidebar list.',
      'Type or Write by hand: at the end of every entry and note there’s now a clear choice of how to add more. Type carries on below whatever is there (even after handwriting), and Write by hand adds a handwritten page at the end. On a computer, one click on handwriting now opens it to change or carry on.',
    ],
    improved: [
      'Shortcuts: Ctrl+1 Diary, Ctrl+2 Journal, Ctrl+3 Bible, Ctrl+4 Week, Ctrl+5 Photos, Ctrl+6 Book. Ctrl+N makes a new note when you’re in the Journal.',
    ],
  },
  {
    v: '1.37.0', date: '2026-11-26', title: 'Handwriting that belongs on the page',
    new: [
      'Write by hand: Add a page. Press Add a page (on the toolbar, or under the last page) to carry on writing on a fresh page, up to 12 pages in one go. A new page is also added by itself when you write near the bottom, and the page moves up after a line near the bottom of the screen, so a long thought keeps flowing.',
    ],
    improved: [
      'Handwriting now sits on your journal page like your typed writing does: just the ink, with no card, ruled paper or shadow around it, and lightened in dark mode. Blank stretches (like the rest of a page you moved on from) are closed up. Pages you’ve already written show the new way too.',
      'The writing pad uses the journal’s own paper (light or dark) with the entry’s date at the top, and light ink on the dark page in dark mode.',
    ],
  },
  {
    v: '1.36.0', date: '2026-11-23', title: 'WellWrite on the Mac',
    new: [
      'WellWrite for Mac: one download (WellWrite-1.36.0.dmg) for Intel and Apple-silicon Macs. It has the same journal, Bible study, book and Google Drive sync as Windows, with a proper Mac menu bar, so ⌘C, ⌘V, ⌘Z and the other usual shortcuts work, and shortcut hints show ⌘ instead of Ctrl.',
      'Mac: WellWrite can open at login and wait in the menu bar, and closing the window keeps it there, like Windows’ system tray. Quit it from the menu bar icon or with ⌘Q.',
      'Mac: when a new version is out, WellWrite tells you and the Download button opens the release page. (The Mac app isn’t signed by Apple yet, so it can’t update itself the way the Windows app does.)',
    ],
  },
  {
    v: '1.35.1', date: '2026-11-22', title: 'Drag your chapters into order',
    new: [
      'Book: drag chapters into order. Hold a chapter anywhere (the ⋮⋮ handle shows where) and drop it where it belongs; the others make room and the chapter numbers follow the new order as you drag. Alt+↑ and Alt+↓ move the selected chapter too, and the ↑ ↓ buttons still work.',
    ],
  },
  {
    v: '1.35.0', date: '2026-11-21', title: 'Writing tools for your book',
    new: [
      'Book: fold the sidebar away for more room to write, with the button at the top left of the Book or Ctrl+\\. WellWrite remembers it, and the other sections keep the sidebar.',
      'Book: more formatting. Choose a paragraph style (body text, heading, subheading, quotation, or poem and verse), and use bold, italic, underline, strikethrough, superscript for verse numbers, bulleted and numbered lists, alignment (left, centre, right, justified), indents (Tab and Shift+Tab), scene breaks, page breaks, clear formatting, undo and redo.',
      'Book: the Poem style keeps a poem’s lines together, with a blank line between stanzas, instead of a full paragraph gap after every line.',
      'Book: Page & text settings for the whole book: font, size, line spacing, space between paragraphs, first-line indent, justified text, page size (A4, Letter, A5 or 6 × 9 inch) and margins. Your writing shows on a page the width of your paper, and Export to Word follows the same settings, so the document looks the way it does on screen.',
    ],
    fixed: [
      'Book: the first line of a new chapter can now be given a style, and a stray “null” no longer appears at the top of the passage.',
    ],
  },
  {
    v: '1.34.1', date: '2026-11-21', title: 'Bible study beside your book',
    new: [
      'Book: a Study tab beside each chapter. Write a Bible study of the chapter’s passage in any style, read the studies you’ve already written on it, ask follow-up questions, and add a whole study, or just the part you select, to the chapter’s notes. Studies written here are saved to Your studies in the Bible section too.',
    ],
  },
  {
    v: '1.34.0', date: '2026-11-21', title: 'Write a book',
    new: [
      'Write a book (Windows): an optional Book section for writing a book over months. Switch it on in Settings → General → Write a book, and a Book tab appears beside Journal, Bible, Week and Photos (Ctrl+5).',
      'The Book section shows your progress towards your word goal (50,000 to start with) on a progress bar, with a marker for where an even pace would put you. It shows your words today and this week, how many words a week finish the draft by its due date (six months from the day you start), and whether you’re ahead or behind.',
      'Plan your book as chapters: a working title, the passage of John it reflects on, an outline, and a status (Planned, Drafting, Revising, Done). Reorder or remove chapters as the book takes shape.',
      'Write each chapter with its passage beside you: the passage of John is on the left, in your Bible version with its verses marked, and you can look up any other passage there too. Your writing is on the right, saved as you type, with its word count.',
      'Export your book as a Word document: a title page, then each chapter on a new page with its heading and passage.',
      'Your book is kept inside your encrypted journal and synced through Google Drive like your entries, chapter by chapter, so it’s backed up. Writing it is on Windows only.',
    ],
  },
  {
    v: '1.33.14', date: '2026-11-21', title: 'The home page fits your phone again',
    fixed: [
      'Phones: the journal’s home page ran off the right of the screen after 1.33.13. The one-line copyright notice under the verse (for versions like The Message) stretched the cards wider than the screen. The cards now always fit, and the notice shortens with “…” until you tap it.',
    ],
  },
  {
    v: '1.33.13', date: '2026-11-21', title: 'Choose your reading font',
    new: [
      'A choice of reading font, in Settings → General: Newsreader (the original), Literata, Source Serif, Garamond, Lora or Atkinson Hyperlegible. It changes the text of your journal, the Bible, quotes and your studies, with a preview as you choose. The fonts come with the app, so they work offline.',
    ],
    improved: [
      'The Bible reader’s toolbar is tidier on Windows: the chapter and its arrows are one control, and Listen, the version and Search are matching buttons.',
    ],
    fixed: [
      'The copyright notice under the verse of the day (for versions like The Message) no longer squeezes into a narrow column over the card. It shows one line, and the whole notice when tapped.',
    ],
  },
  {
    v: '1.33.12', date: '2026-11-20', title: 'Studies that keep going, and say what they’re doing',
    improved: [
      'Bible study: a study keeps writing when you leave it, whether you switch to another part of WellWrite, switch to another app, or the journal locks. When you come back it carries on where it is, or shows the finished study if it’s done (it’s saved to Your studies either way).',
      'Bible study: while a study is written, WellWrite says what it’s actually doing: which commentaries it’s reading (“Reading 6 passages from Robertson, Vincent and Tyndale Open Study Notes…”), which part it’s writing, and when it’s checking quotations against the sources.',
      'Bible study: studies are written for readers today. They carry the old commentators’ insights into modern language and modern life, and no longer remark on what the sources don’t cover or apologise for older references.',
    ],
  },
  {
    v: '1.33.11', date: '2026-11-20', title: 'Tyndale study notes and Bible dictionary',
    new: [
      'Bible study: two new library packs from Tyndale House Publishers, openly licensed: the Tyndale Open Study Notes (2022), with modern study notes on every book of the Bible, theme articles, profiles of Bible people and book introductions; and the Tyndale Open Bible Dictionary (2023), on the people, places, customs and ideas of the Bible. Download them in Settings → Bible study. Studies then draw on Tyndale’s notes alongside the classic commentaries, with Tyndale credited in the sources.',
    ],
  },
  {
    v: '1.33.10', date: '2026-11-20', title: 'Shorter study pages',
    improved: [
      'Bible study: the sources fold away under “Sources” so a study ends with the study. Tap to see them. Studies saved to your journal fold their sources the same way, and print or export with them open. Each credit now says “Public domain” once, not twice.',
    ],
  },
  {
    v: '1.33.9', date: '2026-11-19', title: 'Study the verse of the day',
    new: [
      'The verse of the day has a Study button. It opens Bible study on that verse, ready to write a study or read what the commentaries say.',
    ],
  },
  {
    v: '1.33.8', date: '2026-11-19', title: 'Bible study settings scroll on phones',
    fixed: [
      'Phones: Settings → Bible study wouldn’t scroll, so the library downloads further down couldn’t be reached. Long settings sections now scroll on a phone.',
      'Bible study settings: a stray “null” no longer appears under the library, and the model notes give today’s cost per study (DeepSeek Flash is about 1–2¢ now that it thinks more carefully).',
    ],
  },
  {
    v: '1.33.7', date: '2026-11-19', title: 'Your AI key reaches every device',
    fixed: [
      'Bible study: the OpenRouter key didn’t reach your other devices unless you’d first opened Bible study on the device that had it. Now it’s shared as soon as the journal is unlocked and with every sync, and an open Bible study settings page updates as soon as the key arrives.',
    ],
  },
  {
    v: '1.33.6', date: '2026-11-19', title: 'Enter your AI key once',
    improved: [
      'Bible study: your OpenRouter key now syncs. Enter it once and every device you sign in to has it after its next sync, so there’s no pasting it on each phone and PC. It travels inside your encrypted journal and sync, never in plain text. If a device already has the key, it shares it the first time it opens this version. Removing the key in Settings removes it from every device.',
    ],
  },
  {
    v: '1.33.5', date: '2026-11-19', title: 'Teaching Study, and Barclay one click away',
    new: [
      'Bible study: a new Teaching Study style, for when you want to understand a passage rather than sit with it. It explains what the words meant to the people who first heard them, brings in the history and customs behind them, opens up one Greek or Hebrew word properly, and sets out what the passage teaches as clear numbered points. It’s written fresh from WellWrite’s free commentary library, in plain, warm English. Choose it from the style list when you start a study.',
      'Bible study: on New Testament passages, “Compare with Barclay” opens William Barclay’s Daily Study Bible for that chapter on StudyLight.org, in your browser. His commentary is in copyright, so WellWrite links to it rather than using it.',
    ],
  },
  {
    v: '1.33.4', date: '2026-11-19', title: 'More thoughtful Bible studies',
    improved: [
      'Bible study: studies and follow-up answers are now more considered. The AI is given time to think the passage through properly before it writes, with plenty of room left for the answer itself, and follow-up answers can run to several unhurried paragraphs (about 400 to 700 words) rather than a short reply. A study still costs only about a cent or two.',
    ],
  },
  {
    v: '1.33.3', date: '2026-11-19', title: 'Bible study answers finish properly',
    fixed: [
      'Bible study: answers to “Ask about this passage” could stop mid-sentence. The default AI (DeepSeek Flash) thinks before it writes, and the thinking was using up the words allowed for the answer. It’s now asked to think lightly, each answer and study is allowed far more room, and if an answer is ever cut short WellWrite says so instead of leaving it hanging.',
      'Bible study: the “From:” line under an answer listed the same book several times. Each book now appears once.',
    ],
  },
  {
    v: '1.33.2', date: '2026-11-19', title: 'Saving your OpenRouter key',
    fixed: [
      'Settings → Bible study: pressing Save on your OpenRouter key could seem to do nothing. If OpenRouter turned the key down, or couldn’t be reached, the message appeared behind the Settings window where it couldn’t be seen. Now it shows right under the key box (“Checking your key with OpenRouter…”, then what happened), and the check gives up after 20 seconds rather than waiting for ever. Library downloads and Check credit report there too.',
    ],
  },
  {
    v: '1.33.1', date: '2026-11-19', title: 'WellWrite opens on phones again',
    fixed: [
      'Android: 1.33.0 closed as soon as it opened. A line in the new Bible study used a kind of letter-matching the phone app’s engine can’t do, so the engine couldn’t start. That’s rewritten, and Bible study’s accent handling (Greek too) now works the same on phones as on Windows. Your journal was never touched.',
      'If WellWrite’s engine ever can’t start on a phone again, it says so, with a button to get the newest version, instead of closing.',
      'Behind the scenes: every release is now opened on an Android emulator first, and the phone app is only published if it opens and saves an entry there.',
    ],
  },
  {
    v: '1.33.0', date: '2026-11-19', title: 'Bible study',
    new: [
      'A Study tab in the Bible. Choose a passage (or tap verses in the reader and choose Study), today’s reading, a theme, something on your mind, or Surprise me, and WellWrite writes a study of it: the passage, its background, Greek and Hebrew words, commentary, what it means for today, a contemplative reflection, two or three questions for your journal and a closing prayer.',
      'Six kinds of study: Daily Devotional, Deep Bible Study, Lectio Divina, Public Theology, Personal Reflection and Theological Exploration, each short, standard or extended. Ask follow-up questions about the passage underneath.',
      'Studies are written from a library of public-domain commentaries and classics, downloaded once in Settings → Bible study: F. B. Meyer, Hastings’ Great Texts of the Bible, Robertson’s Word Pictures, Vincent’s Word Studies, Edersheim, and Thomas à Kempis, Brother Lawrence, Teresa of Ávila, John of the Cross, Julian of Norwich, Augustine and The Cloud of Unknowing. Every source is shown with its credit; “What the sources say” shows them without any AI.',
      'Write your reflection under the study’s question and save it to your journal, in a new Bible study category. Bookmark passages from the sources, keep a private prayer list, and look back at your studies.',
      'Studies are written by AI through your own OpenRouter account (openrouter.ai): add your key in Settings → Bible study. A study costs a fraction of a cent with the default model. Quotations and Greek and Hebrew words are checked against the sources before you see them.',
    ],
    improved: [
      'Your journal stays private: nothing from it is sent to the AI unless you turn on “Let Bible study read my journal”, and even then you see the exact words first and choose them. Bookmarks and your prayer list sync between your devices, encrypted, like everything else.',
    ],
    fixed: [
      'Sync sometimes didn’t tell the page about changes it had just brought in (when a second round followed straight on), so new quotes from another device could take a moment longer to appear.',
    ],
  },
  {
    v: '1.32.1', date: '2026-11-16', title: 'All your quotes on every device',
    fixed: [
      'Quotes from your readings file stopped syncing after the first time: when the file changed, the new quotes stayed on that computer. Now changes to your readings file go to your other devices, and readings taken out of the file go from them too.',
      'Sync could replace one device’s quotes with another’s (whichever changed last), so quotes added on two devices around the same time could be lost, and a newly connected device could briefly take quotes away. Now your quotes are merged: everything from every device is kept, and a quote you delete stays deleted everywhere.',
    ],
  },
  {
    v: '1.32.0', date: '2026-11-15', title: 'Swipe between entries',
    new: [
      'On a phone or tablet, swipe across an entry to move through your journal: right for the entry before, left for the next. Past your newest entry it goes to today’s page. (Start the swipe a little in from the edge: the very edge is Android’s Back.)',
    ],
    improved: [
      'Back (or swiping in from the edge) on an older entry brings you to today. On today’s page it asks you to swipe back again before WellWrite closes, so a stray swipe doesn’t close it.',
    ],
  },
  {
    v: '1.31.4', date: '2026-11-15', title: 'The prayer bell opens the prayer',
    fixed: [
      'Android: tapping the prayer bell’s notification when WellWrite was closed opened the journal, not the prayer. The tap reached WellWrite before it was ready and was lost. Now it waits: the prayer opens once the journal is open (or the lock screen says “unlock to pray”).',
    ],
    improved: [
      'Today’s prayer card has Pause for prayer, to pray the hour’s prayer whenever you like (it’s also in the ⋯ menu).',
      'A Bible version’s copyright notice under the day’s verse takes one line; tap it to read it all.',
    ],
  },
  {
    v: '1.31.3', date: '2026-11-15', title: 'Duplicate entries: the real fix',
    fixed: [
      'Writing an entry with sync on kept making copies of it, titled “(from another device)”, even on one device. Google Drive renumbers its files a little after each upload, and WellWrite took the new number as a change made elsewhere; with your own typing since, it looked like two edits, and it kept your earlier draft as a copy, again with each save. Now a file that says what it said at the last sync isn’t a change, whatever its number.',
      'The copies already made are tidied away on the next sync, on all your devices: exact duplicates, and earlier drafts whose every word is in the entry. A copy with anything of its own in it is kept, so nothing you wrote is lost.',
    ],
  },
  {
    v: '1.31.2', date: '2026-11-15', title: 'No more duplicate entries from sync',
    fixed: [
      'Sync kept making copies of an entry, titled “(from another device)”, that were exactly the same as the entry. Saving an entry without changing anything (opening it, tapping into it, a keyboard’s stray keystroke) used to count as an edit, so writing on one device while the other had the same entry open looked like two edits. Now a save that changes nothing isn’t an edit, and two versions that say the same thing aren’t a conflict.',
      'The duplicate copies already made are tidied away by themselves on the next sync, on all your devices. Only exact duplicates are removed: a copy with anything different in it is kept, so nothing you wrote is lost.',
    ],
  },
  {
    v: '1.31.1', date: '2026-11-14', title: 'A tidier Bible bar on phones',
    improved: [
      'On a phone, the bar above a chapter fits on one line: ‹ Matt 13 ▾ ›, then Listen and the version as two matching buttons. Long book names are shortened there (the full name is the heading underneath), and the second Search button is gone: Search is the tab above.',
    ],
    fixed: [
      'Versions that don’t number every verse (like The Message) no longer show “0” before each paragraph.',
    ],
  },
  {
    v: '1.31.0', date: '2026-11-14', title: 'Listen to the Bible',
    new: [
      'Listen: in the Bible, tap Listen (the headphones) to hear the chapter read aloud: the World English Bible, read by Winfred Henson. It streams a chapter at a time from eBible.org, so there’s nothing to download first (it uses about 1 MB a minute).',
      'The player stays at the bottom while you read, write or look at photos: play and pause, back or forward 15 seconds, drag to any point, and choose the speed (1×, 1.25×, 1.5×, 0.75×).',
      'At the end of a chapter it goes on to the next, and if you’re reading along the page turns with it.',
      'On Android it keeps going with the screen off, with a Listening notification to pause or stop it. It also keeps going if the journal locks.',
    ],
  },
  {
    v: '1.30.2', date: '2026-11-14', title: 'The prayer stays when you tap the bell',
    fixed: [
      'Tapping the prayer bell’s notification when WellWrite had been away for a while showed the prayer, then the journal locked and the prayer vanished. Now the lock screen says “Morning prayer: unlock to pray”, and the prayer opens as soon as you unlock.',
      'Pause for prayer opens at the top, with the hour and the verse, rather than scrolled down to Amen; prayers keep their line breaks.',
    ],
  },
  {
    v: '1.30.1', date: '2026-11-14', title: 'Shorter credits',
    improved: [
      'Who wrote a quote or prayer now takes one line under it. Tap the line, or Credit, to see the full source, credit and licence; tap again to fold it away. On a phone this saves several lines on every prayer.',
    ],
  },
  {
    v: '1.30.0', date: '2026-11-14', title: 'A prayer for the morning, the day and the evening',
    new: [
      'The prayer for today now changes through the day: a prayer for the morning until noon, another for the day until six, and one for the evening after that. The page changes by itself when the hour turns.',
      'Prayers written for an hour come at that hour: I Arise Today and the morning collects in the morning; Compline, Evensong and “I lie down tonight” in the evening. Mornings and evenings take turns to have one; the rest of the time it’s one of the prayers that suit any hour.',
      'Feast days keep their own prayers, at their own hour: Easter Day’s in the morning.',
      'Pause for prayer at the morning bell prays the morning’s prayer, and at the evening and night bells, the evening’s.',
    ],
    fixed: [
      'With the prayer bell on, WellWrite no longer holds up Windows shutting down, restarting or signing out: it saves and closes straight away.',
      'Settings → Prayer bell no longer shows “nullnullnull” when the bell is off.',
      'If Settings (or any window inside WellWrite) is ever still showing after you close it, it’s now hidden anyway, and the problems log notes it.',
    ],
  },
  {
    v: '1.29.0', date: '2026-11-14', title: 'A prayer for each day',
    new: [
      'Prayer for today: a prayer under the quote and verse each day, following the Christian year, with its own prayer on Ash Wednesday, through Holy Week, on Easter Day, Pentecost, Christmas Eve and Christmas Day. Turn it off in Settings → Quotes & readings.',
      '365 Daily prayers come built in: Celtic prayers from the Carmina Gadelica, Augustine, Thomas à Kempis, Anselm, Columba, the old sacramentaries and more, chosen for quiet, reflective prayer from A Collection of Prayers. Each carries its credit and licence.',
      'Say what you think of each prayer: “I like this” keeps it in your favourites; “Not for me” means it won’t come again (with Undo). Both sync between your devices.',
      'In the morning, Pause for prayer prays the day’s prayer.',
      'Share prayers (Your quotes → Share prayers…): save the prayers you like and your own as a prayer pack that anyone with WellWrite can add with Import from a file. Every prayer keeps its credit and licence; changed copies of licensed prayers stay with you.',
    ],
  },
  {
    v: '1.28.0', date: '2026-11-14', title: 'More Bible versions for everyone',
    new: [
      'More Bible versions, shared by WellWrite: choose them in Settings → Bible with no API key of your own. Your own key still works, and is used first if you add one.',
    ],
  },
  {
    v: '1.27.0', date: '2026-11-14', title: 'The prayer bell, and a week without your password',
    new: [
      'The prayer bell (Settings → Prayer bell): three soft strikes of a bell at the hours you choose (morning, midday, afternoon, evening, night), inviting you to stop and pray. It’s off until you turn it on, and set on each device separately.',
      'Each bell carries a line of Scripture for that hour. Tap it for “Pause for prayer”: a verse, a prayer from the Daily Office (and sometimes one of your own), then Amen, or Write a line in today’s entry.',
      'Easy to quiet: Mute today on every notification, in the menu and in Settings; weekdays only; or a silent notification instead of the bell.',
      'On Windows the bell rings while WellWrite runs, so with the bell on, closing the window keeps WellWrite in the tray (by the clock), with Open, Mute today and Quit. It can start with Windows.',
      'On Android it rings even when WellWrite is closed, and after the phone restarts.',
      'Remember my password can now last a day or a week, and the password screen has “Don’t ask again on this computer for a week”.',
    ],
    improved: [
      'A trusted computer or phone no longer locks just because you minimised WellWrite or switched apps. It still locks after the inactivity time, and opens again with one click.',
    ],
  },
  {
    v: '1.26.1', date: '2026-11-13', title: 'Less empty space at the top',
    fixed: [
      'The big gap above the quote and verse, before you start today’s entry, is gone, and an entry’s page starts a little higher too.',
    ],
  },
  {
    v: '1.26.0', date: '2026-11-12', title: 'Your quotes sync too',
    new: [
      'Your quotes now sync between your devices along with your entries: quotes you add, edit or delete, your favourites, and changes to the built-in readings (deleting one, or editing its themes).',
      'The first time each device syncs its quotes, nothing is lost: quotes from both devices are kept, and favourites and deletions from both count.',
    ],
  },
  {
    v: '1.25.5', date: '2026-11-12', title: 'Turning on sync no longer says “Journal is locked”',
    fixed: [
      'While you sign in to Google in the browser, WellWrite no longer locks itself (with “Lock when I leave WellWrite” or the inactivity timer). That lock is what made turning on sync fail with “Journal is locked”.',
      'If the journal does lock before sync is turned on, unlocking it carries straight on to turning sync on.',
      'On phones and tablets, touching and scrolling count as activity, so reading for a while doesn’t lock the journal.',
    ],
  },
  {
    v: '1.25.4', date: '2026-11-12', title: 'Connect Google Drive on the phone',
    fixed: [
      'On Android, “Connect Google Drive” did nothing (the screen just flickered): the phone app was missing that step. It now opens Google’s sign-in in your browser.',
      'While you sign in, WellWrite stays awake (a quiet “Signing in to Google” notification shows), so Android doesn’t freeze it before Google hands back.',
      'When you’ve signed in, the browser takes you straight back to WellWrite, with a “Back to WellWrite” button if it doesn’t.',
    ],
  },
  {
    v: '1.25.3', date: '2026-11-12', title: 'Google Drive switched on (properly)',
    fixed: ['Google Drive sign-in works on Windows and Android, so you can turn on sync and backups to Drive. (1.25.2 was built with the Google details in the wrong shape.)'],
  },
  {
    v: '1.25.2', date: '2026-11-12', title: 'Google Drive switched on',
    fixed: ['Google Drive now works, on Windows and Android: sync between your devices and automatic backups to Drive. (Earlier versions were built without the Google connection.)'],
  },
  {
    v: '1.25.1', date: '2026-11-12', title: 'A sure way out of Settings',
    fixed: [
      'Settings has a ✕ at the top as well as Done, on the computer and the phone.',
      'On phones, Done and the end of each Settings page stay clear of the navigation bar.',
    ],
    new: [
      'The problems log is on the phone too: Settings → About → Show log, with a Copy button. It records when Settings opens and closes, so if it ever won’t close, the log says why. It never contains your entries.',
    ],
  },
  {
    v: '1.25.0', date: '2026-11-11', title: 'Sync between your devices',
    new: [
      'Settings → Sync keeps your journal the same on your computer, phone and tablet, through your own Google Drive. Anyone can use it with their own Google account.',
      'Everything is encrypted with your journal password before it leaves the device, so Google only sees scrambled files (in a “WellWrite sync” folder).',
      'Changes go up a few seconds after you stop writing, and come down when WellWrite opens and every few minutes. The status bar says Synced, Syncing… or Not synced.',
      'Deleting an entry deletes it everywhere. If the same entry is changed on two devices before they sync, both versions are kept, the other titled “(from another device)”. An edit beats a delete.',
      'Entries and categories sync. Quotes, settings and week pictures stay on each device.',
      'Google Drive now works on Android too: sign in through your phone’s browser, then come back to WellWrite.',
    ],
  },
  {
    v: '1.24.2', date: '2026-11-11', title: 'Settings always closes',
    fixed: [
      'Done and Esc always close Settings (and other windows like Your quotes), even if something inside has gone wrong.',
      'If WellWrite ever stops responding, it offers to reload. Your entries are saved as you type.',
    ],
    new: ['Settings → About → Problems log: a file of error messages (never your entries) that shows what went wrong if something misbehaves.'],
  },
  {
    v: '1.24.1', date: '2026-11-11', title: 'Handwriting on the phone',
    improved: [
      'On a phone the pen button comes first in the formatting bar above the keyboard, so it’s visible without scrolling.',
      '“Write by hand” is in the ⋯ menu too, so it doesn’t need the keyboard up.',
      'On a phone the writing page is wider than the screen so the lines are far enough apart to write between. Scroll it in any direction with a finger.',
      'The keyboard goes away while you write by hand.',
    ],
  },
  {
    v: '1.24.0', date: '2026-11-11', title: 'What’s new',
    new: ['Settings → What’s new: every version of WellWrite since the first, with what was added, improved and fixed, and when.'],
  },
  {
    v: '1.23.0', date: '2026-11-11', title: 'Write by hand',
    new: [
      'Handwriting: the pen button in the toolbar opens a lined page to write on with a pen, finger or mouse. Lines get thicker the harder you press. Choose from four ink colours and three pen sizes, with an eraser, undo and redo.',
      'Handwritten pages go into the entry, encrypted with everything else. Tap one on a tablet (or double-click on Windows) to add to it or delete it.',
      'Every pen stroke is kept with its pressure and timing, so handwriting can later be turned into typed text.',
      'Once a pen has been used, a finger scrolls the page instead of writing, so a resting palm leaves no marks.',
    ],
    improved: [
      'Tighter paragraph spacing. A blank line between paragraphs now adds a little space rather than a whole empty line.',
      'Handwritten pages aren’t counted as photos and don’t appear in the Photos view.',
    ],
  },
  {
    v: '1.22.0', date: '2026-11-05', title: 'Delete a single photo',
    new: ['Delete one photo without touching the rest of the entry: tap it (or double-click on Windows) and choose Delete photo, or do it from the Photos view.'],
  },
  {
    v: '1.21.1', date: '2026-11-05', title: 'Tablets',
    improved: ['Tablets get the phone layout when held upright, and the full layout with a camera button and bigger touch targets when turned sideways.'],
  },
  {
    v: '1.21.0', date: '2026-11-05', title: 'Updates inside the phone app',
    new: ['On Android, new versions download and install from inside WellWrite.', 'Swipe left or right to move between Bible chapters.'],
  },
  {
    v: '1.20.1', date: '2026-11-05', title: 'Finding updates on the phone',
    improved: ['New versions are easier to spot on the phone: in the ⋯ menu, as a dot on the menu buttons, and in Settings → About.'],
  },
  {
    v: '1.20.0', date: '2026-11-05', title: 'A proper phone app',
    new: ['Bottom tab bar with the camera in the middle, and a top bar with New entry and a ⋯ menu.', 'Settings on the phone is a list of sections, each with its own page.'],
    improved: ['Formatting buttons sit above the keyboard, and the keyboard only appears when you’re typing.', 'The theme setting works on Android, with matching status bar colours.'],
    fixed: ['Nothing overlaps or runs off the screen on a phone.', 'The Back button goes where you expect, ending at the journal.'],
  },
  {
    v: '1.19.0', date: '2026-11-05', title: 'A photo journal',
    new: [
      'Camera button: a photo goes straight into today’s entry, ready for a caption.',
      'Photos from your gallery start an entry on the day they were taken.',
      'Photos view: every photo in your journal, newest first, by month. Tap one to open its entry.',
    ],
  },
  {
    v: '1.18.0', date: '2026-11-05', title: 'WellWrite for Android',
    new: ['WellWrite on Android phones, with the same journal, encryption and features as on Windows, laid out for a phone.'],
  },
  {
    v: '1.17.0', date: '2026-11-02', title: 'A Bible to read and search',
    new: [
      'The Bible tab has Read, Search and Plans.',
      'Read any book and chapter in your version, with verse numbers, headings and poetry set out. WellWrite remembers where you were.',
      'Tap verses to select them, then copy them or “Write about this” to put them in today’s entry with the reference.',
      'Search by words, a phrase in quotes, or a reference typed any common way (Jn 3:16, 1 Cor 13, Ps 23). The built-in versions search offline.',
    ],
  },
  {
    v: '1.16.0', date: '2026-11-02', title: 'Writers’ lives; a tidier sidebar',
    new: [
      'Tap a writer’s name under any quote for a short biography and their journey with God. “Read more” opens a full page with their life, what shaped their faith, what to read next, and their quotes in your collection. 31 writers.',
      'All entries: a page with every entry, with search and filters for category, tag and month.',
    ],
    improved: ['The sidebar shows your two most recent days, then “All entries”.'],
  },
  {
    v: '1.15.1', date: '2026-11-01', title: 'Classics in contemporary English',
    improved: ['All 147 classics readings are in contemporary English (no thee/thou or old word order), with the same meaning and voice. Brother Lawrence’s reported sayings are in his own first person.'],
  },
  {
    v: '1.15.0', date: '2026-11-01', title: 'Classics of Christian formation',
    new: [
      '147 readings from the classics, built in: Julian of Norwich, Teresa of Ávila, John of the Cross, Brother Lawrence, Thomas à Kempis, Thérèse of Lisieux, de Caussade, Francis de Sales, The Cloud of Unknowing, Evelyn Underhill, Augustine and others. Each quote was checked word for word against its source.',
      'Each built-in collection has its own on/off switch in Settings → Quotes & readings.',
    ],
  },
  {
    v: '1.14.0', date: '2026-11-01', title: 'An edited set of built-in writing',
    improved: [
      'The built-in writing was reviewed for a wider reader. Pieces for particular people or occasions were removed, themes were corrected, and psalm passages that stopped mid-sentence now run to its end (181 pieces).',
      'Your own prayers and blessings come once a year each, in the week that suits them best.',
    ],
  },
  {
    v: '1.13.0', date: '2026-10-31', title: 'Settings in tabs',
    improved: ['Settings is a page with tabs: General, Quotes & readings, Bible, Privacy & lock, Backups, WordPress and About. It opens on the tab you used last.'],
    fixed: ['Long entry titles wrap onto more lines instead of being cut off.'],
  },
  {
    v: '1.12.0', date: '2026-10-31', title: 'Post to WordPress',
    new: [
      'Connect your own WordPress site in Settings, then “Post to WordPress” on an entry. Headings, formatting, lists, quotes, photos, date, category and tags carry over.',
      'Posts start as drafts. “Update post” changes the same post later, and nothing is sent unless you press the button.',
    ],
  },
  {
    v: '1.11.2', date: '2026-10-31', title: 'Switch Bible version from the verse',
    new: ['Tap the version name under any verse to switch versions everywhere.'],
    improved: ['Connecting an API.Bible key adds the popular English versions your plan allows (NIV, ESV, NLT, NKJV and others) straight away.'],
  },
  {
    v: '1.11.1', date: '2026-10-31', title: 'Variety in the daily readings',
    fixed: ['The same writer never appears two days running.'],
  },
  {
    v: '1.11.0', date: '2026-10-31', title: 'Pieces for their own day',
    new: ['A piece can belong to a day (Good Friday, Easter Day, Christmas Day, Anzac Day, Mother’s Day…) or a season (Lent, Advent…). It appears only then, and on its own day it comes first.'],
    improved: ['Built-in excerpts were widened so each makes sense on its own.'],
  },
  {
    v: '1.10.0', date: '2026-10-31', title: 'More Bible versions',
    new: [
      'Connect an API.Bible key to add more translations, used in the verse of the day, weekly pages and reading plans. The key is kept encrypted on this computer.',
      'If you’re offline, the built-in World English Bible is shown instead.',
    ],
  },
  {
    v: '1.9.0', date: '2026-10-31', title: 'A picture for every week',
    new: [
      'A picture for each week: public-domain paintings and NASA photos, credited under the picture and kept in your journal. Use your own picture or remove it.',
      'Readings are planned across the year, so every quote has its turn before any repeats.',
    ],
    improved: ['Settings and Your quotes fill the window.'],
  },
  {
    v: '1.8.1', date: '2026-10-31', title: 'Quote and verse above every entry',
    improved: [
      'Every entry shows the quote and verse for its own day, and both are shown by default.',
      'Bible poetry on the Week page is set out one line per line, as printed Bibles do.',
    ],
  },
  {
    v: '1.8.0', date: '2026-10-31', title: 'Readings that keep themselves up to date',
    new: [
      '204 built-in psalm passages, poems, prayers, blessings and reflections by Chris Gribble, updated with the app.',
      'Your readings file: choose a text file of quotes once, and WellWrite keeps your collection in step with it, without duplicates.',
    ],
  },
  {
    v: '1.7.2', date: '2026-10-31', title: 'Psalms as reflections',
    improved: ['Your psalms always become the weekly Reflection.'],
    new: ['In Your quotes, delete all the quotes a filter or search is showing at once.'],
  },
  {
    v: '1.7.1', date: '2026-10-31', title: 'Longer writing as the Reflection',
    improved: ['Longer pieces of your own writing become the week’s Reflection; shorter ones join the daily readings.'],
    fixed: ['Importing a poem with dash lines inside it no longer mistakes them for the writer’s name.'],
  },
  {
    v: '1.7.0', date: '2026-10-31', title: 'The weekly page',
    new: [
      'The Week page, laid out like a devotional book: theme, Bible verses, a reflection, today’s quote and question, readings, a prayer and a benediction. 90 weeks written for the year.',
      'Mark quotes as your own writing (poem, psalm, prayer, blessing, reflection), and they take their place in the weekly pages.',
    ],
  },
  {
    v: '1.6.0', date: '2026-10-31', title: 'A year of themes',
    new: [
      'Each day’s quote and writing question follow the Christian year (Advent, Lent, Easter, Pentecost…) or a theme for the month.',
      '“Write about this” brings the question into your entry.',
    ],
  },
  {
    v: '1.5.1', date: '2026-10-31', title: 'Remember my password',
    new: ['Settings → Privacy: ask for your password every time, remember it for an hour, or trust this computer. Your writing is still hidden whenever WellWrite locks.'],
    fixed: ['A stray “null” in Settings on an empty journal.'],
  },
  {
    v: '1.5.0', date: '2026-10-31', title: 'Quotes and Bible reading plans',
    new: [
      'Quote of the day from your own encrypted collection, with a starter set, favourites, and Kindle import.',
      'Bible reading plans (a year, the New Testament, the Gospels, Psalms & Proverbs) with WEB and KJV built in, and a verse of the day.',
      'Journal, Bible and Quote views.',
    ],
  },
  {
    v: '1.4.0', date: '2026-10-30', title: 'Categories and Tags tabs',
    new: ['Sidebar tabs for Calendar, Categories and Tags, with counts.', 'Subcategories, two levels deep.'],
  },
  {
    v: '1.3.2', date: '2026-10-30', title: 'Version in the sidebar',
    new: ['The version number shows in the sidebar. Click it to check for updates.'],
  },
  {
    v: '1.3.1', date: '2026-10-30', title: 'Entries titled with their date',
    improved: ['A new entry’s title starts as its date. Add to it or replace it.'],
  },
  {
    v: '1.3.0', date: '2026-10-30', title: 'Categories and links between entries',
    new: [
      'Categories with colours, and a sidebar filter.',
      'Link entries by typing [[, and see what each entry links to, is linked from, and shares tags with.',
      'Click a tag to see every entry with it.',
    ],
  },
  {
    v: '1.2.2', date: '2026-10-30', title: 'Show/hide password',
    new: ['Every password box has a show/hide button.'],
    improved: ['The WellWrite name uses Calibri.'],
  },
  {
    v: '1.2.1', date: '2026-10-30', title: 'Calendar fix',
    fixed: ['Clicking an empty day in the calendar opens a blank page for that day instead of showing the last entry.'],
  },
  {
    v: '1.2.0', date: '2026-10-30', title: 'Daybook becomes WellWrite',
    improved: ['The app was renamed from Daybook to WellWrite. Your journal moved across automatically, and old .daybook backups still restore.'],
  },
  {
    v: '1.1.0', date: '2026-10-30', title: 'Automatic backups',
    new: ['Encrypted backups daily, weekly or on close, to a folder on this computer, to Google Drive, or both, keeping the newest few. A reminder appears if backups stop working.'],
  },
  {
    v: '1.0.1', date: '2026-10-28', title: 'The first version (as Daybook)',
    new: ['A private, encrypted desktop journal for Windows: calendar, search, tags, rich text and photos, a password lock, and automatic updates.'],
  },
];
if (typeof window !== 'undefined') window.WellWriteChangelog = WELLWRITE_CHANGELOG;
if (typeof module !== 'undefined') module.exports = WELLWRITE_CHANGELOG;
