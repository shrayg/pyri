Add New Item tab in the Library Page Feature

In the /s3/library.html there is a tab labeled Add New Item. There are three cards on it. Add Epub, import from project guthenberg, and ask admin for a book.

The first card should open your browser and allow you to upload an epub book. Create client side validation for the mime type. After that, an ajax call to the api uploads the book and calls the Book Content Parser. Make sure you give the ajax enough time to parse the book, so the request doesn't time out. Once the book is parsed, you are redirected to the reading interface page to read that book. This interface is yet to be implemented.

The second card is to import books from project gutenberg. We would like to have a modal with search options similar to the ones in the Advanced Search filter here: https://www.gutenberg.org/ebooks/. Use curl mcp to summarize the info on this page: https://www.gutenberg.org/ebooks/offline_catalogs.html. Check options to have a modal to search for books in Project Gutenberg and display the results. You have to be able to choose a book from the result, download the epub version of the book from there, upload it to our app, parse it, and then the app should redirect you to the reading interface. Propose a solution suitable for our tech stack, that does not involve mirroring all project gutenberg books.

The third card is to suggest a book to an admin. This should open a modal with a form where you put title, author, genre, and any other relevant info to get a book. This should be stored in the database with an ajax call, and on successful submission, you should receive a notification. For now only create a mock api request and response since the ticketing feature is not yet implemented.

All books uploaded from this tab are user only books. Make sure that unsuccessful parsing of a book is cleaned up, so that users cannot fill the server space maliciously or unintentionally.

Test with puppeteer mcp, mysql mcp. Test uploading epub books, txt files, pdf files.