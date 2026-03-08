Library start page

Corresponding static HTML file is @/s3/static-model/library.html
Refer to original in /s3/library.html for comparison.

Look at Claude.md for naming convention and other instructions.
The library page has been modified. So is the partial sidebar. Update them.
Here is what has changed.

The segments with filters now have an All Items button, but the Books Articles and PDFs has been moved to a Filter By Type items list with checkboxes. so you can now filter by more than one type. Redo the ajax call.
More Filters is renamed to Filter By Meta. There is a search input in which you can put search keywords to search for books, book contents, notes in books. When a user adds something to this search box, we should indicate that they need to click a button to conduct the search. The button can be the magnifying icon, or a separate button glued to the input field. Check the design-template for ideas. Clicking the button sends an ajax call to the database. The api should return a list of book id's or note id's so that the listing can be loaded (similar to how the other filters work). For now - return random book id's until a suitable search engine is implemented in the backend.

The new section is called What You've Already Read. Lists read books in descending order. There are books which are 100% completed reading. We see a blue tick in the top left, the cover with some transparency, the title, the author, the time it took to read the book. The insight level is taken from a column in the user_reading_progress. Add the column. Remove the grey tags (Business, Innovation). The Revisit Button takes you to the reading page to read again. The Add Notes does the same but it opens the reading page with a get parameter to have the sidebar opened on the notes tab. The reading page is not yet implemented.

Then we have a commented out notes section. These notes cards become visible if the search engine returns results which include user notes. User notes are added to books in the reading page. For now do not create the tables for them. Just expect a result after searching that may include note id's from a user for a book.

Test comprehensively with puppeteer, curl, and mysql. Ensure no console or javascript errors on the page. Refer to .htaccess for url rules. 