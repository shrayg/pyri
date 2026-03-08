Library start page

Corresponding static HTML file is @/s3/static-model/library.html

This feature lists all books available in the library for the user to read as well as options to upload new books. current thought at business logic level: when we launch, there will likely be DRM for copy-righted books but public domain books and user uploaded books won't have DRM.  Each user should only see 1. the books they uploaded and 2. the books they purchased and 3. we will include one common book (public domain) for all the users to get them started. All book metadata is stored in the database. The cover images, and the book contents are stored in a directory on the server. For test purposes, this should be mocked. Use a appropriate icon from the design-template for books without a cover, and download a dummy Lorem Ipsum txt file for all books.
There is a pagination component at the bottom of the books list. Pagination should be implemented as a GET parameter.
There is no pagination design on the static page. Implement one using the @design-template. There should be no more than 8 books shown at a time per page in the 
Above the table, filtering is present. There should be an Ajax request when a user clicks on one of the book segments (All Items, Books, Articles, etc.). Books need to be categorized by whether they are a Book, an Article, or a PDF. When clicking on a segment, it should filter by the selected segment. If All Items is selected - show all books which a user is allowed to see.
If the user clicks on the dropdown filter and chooses to filter By Author, a modal with an input should appear to ask you to enter the name of the author. If you want to filter By Genre, a dropdown with possible Genres should appear. Filtering by rating should open a modal where you choose a star rating with a slider with a rating from 1 to 5. If the design in @design-template has a specific ui element for choosing a star rating, use that instead.
If a filter from the dropdown is active, make the dropdown button active so that it's obvious that there is an active filter in there. Also add a clear filters button, when active filters are selected to easily let users clear all filters.
The show as icons and show as list buttons should change the visual appearance of the list of books.
There are two types of lists: Either a grid view, where you see cards with the cover of the book, its badge, title, author, and reading progress; or a list view which shows this, and additionally the rating, the format, and the date added.
When a user filters the book listing, the API endpoint should only return the ID's of the books, and then requests should be sent to the common book info API to get details about each particular book to put onto the card or list element for it (depending on the chosen visualization).
There is also a sorting dropdown, which should execute an Ajax request to the API, and should resort the list of books when changed.
Each book card has a cover, an optional badge with a tag for the book (Recommended, Favorite, New (added in the last 3 months - configurable period with a constant in the API)).
Genres, and Book info should be aquired from an API call to an endpoint related to books used in multiple pages.
Pagination and listing info should be from an endpoint specific to the library page.
Completion percentage of a book is specific to the current user.
Books can be in any common ebook format and this is shown in the list view of books. Book format is retrieved from the book info from the database using the book info api endpoint.

In the home-app-user.html page, which is already created, adjust the card based on the new feature.
Corresponding static HTML file is @/s3/static-model/home-app-user.html
Make the Reading card dynamic so that the arrows cycle between books which the user has started to read.Clicking on them takes them to reading the book (not yet implemented, 404 error is fine)
