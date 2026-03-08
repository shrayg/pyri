Search Engine Implementation for User Library

Frontend search bar located in /s3/library.html

Implement the search bar functionality. Check row 11 in the 013-Library2.md for information on requirements for the api. Create a components folder for a php script with the following functions: load book contents into the database for searching; returning search results for a user; 
The script may be called from the api, or from another file. 

Search github using the github mcp for libraries to parse book content in the formats available in our project (find formats in the book table). Install them so the script can use them. i don't want basic parsing of books. search in github for well maintained and popular libraries for parsing each format, install with composer, and add to the project, and to the component.
make different classes for the BookContent class with drivers for the different formats which implement the used libraries. Use the proper design pattern.

I have added an e-pub book, and pdf artible to the books folder to test the content upload. Rename them to match name conventions for books, add them to the books table so that you can test the libraries. Create sample short books in the other possible formats for testing purposes (random text, so no licensing errors show up).

Create a console folder with a script which will call the book-searching component to look through book files in the library and add content to the search tables.

Create new tables with fulltext indexes for book content (including book meta-data, if present), and user notes content.
A user can only search for text and notes in the books he can open (public, and his own ones), and inside his own book notes.

Create the user notes table. The user notes can contain a quote from a book, they can pertain to a particular row and page from a book (or character number, if the book file doesn't have pages and rows). Quotes have colors for highlighting. Refer to the static page in /s3/static-model/reading-interface.html for more information about notes and add necessary columns in the database and structure.

Add api endpoint for searching. It should conduct a match against the keywords the user provided.

Add test data to existing books.

Test with puppeteer, mysql, and curl. Run the console script to test adding the book content.

In the frontend, the search is started when a user clicks on the search button in the search bar.
Check if endpoint returns search results and filters the library page as expected.