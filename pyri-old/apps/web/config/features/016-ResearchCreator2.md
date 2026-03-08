Research Creator Page reworked

New static model: /s3/static-model/research-creator.html

The design of the /s3/research-creator page was changed. Refer to task 012 and its report for more information on what it does. Here is how the current page is organized. It has a button in the top right which takes you right to the writing workspace page.
Then we have a search bar which searches accross all your writings, and will filter the writings shown in the next sections. Create the searchbar similarly to the one in the library section where you need to click a button to perform a search. The icon view and list view should also follow the same feel as the library section (/s3/library). Do not that the list view in the static page wrongly lists books. It should list the same writings as the ones in the grid view.
The sorting should be done with an ajax call to the api, the same way it's done in the library page.
The Currently Writing section lists all of your current papers in progress. It shows the title, the genre or purpose of the text in a badge, the date when writing was started next to it. Then we have a short description of what the text is about. Then we have a small text with the number of words written so far, and the last updated time. Clicking on the "Continue Writing" button will take you to the writing dashboard for that text.
The icon view should give you the same information (Disregard what's on it on the static page, as this is books, not the user's writing)
The finished work section lists all the papers that have been finished. The difference from the Currently Writing is that the date shows the finished date, and we have a Revisit button which again takes you to the writing dashboard. The show all completed button extends the number of shown writings to all of yours. So there is no pagination on this page.

Create the database tables and api endpoints. Refer to Claude.md for specifications. Add data to all ddl's.

Refer to the /s3/static-model/writing-workspace.html page for additional information about the writings table structure.

This means that maybe some actions created for the 012 task are not necessary anymore. Templates will not be visible anymore, so adding custom ones will not be possible. We can clean up these api methods. Keep the tables with templates because we can use them to train the AI for the writing workspace.

It is basically an academic paper table (if not called this way) because it will have annotations, document structure typical for an academic work. The difference is that the writing may be more like an article as well. It may be anything - when you start writing, the AI assistant will give you hints about the sections and structure. Note that the text has styling, so decide whether we need to parse the text as plain for searching similarly to the book_content table (refer to the 014 feature). Do not create the writing workspace page in this feature. It will be created in the future. Just make the table structure based on the dashboard and the writing static pages.