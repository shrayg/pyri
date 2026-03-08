Track the reading progress for a book by a user

s3/static-model/reading-interface.html

Analytics for reading displayed in:
s3/static-model/analytics-reading.html

We want to calculate as accurately as possible the reading progress for a book. This is currently partially implemented. When a user has read a section of a book, we want to have a green tick in the TOC. Refer to static model for design. The current design implemented is not accurate in the reading-interface.html. Investigate the logic to find out how many words a user has read for a particular time and keep stats in the database. the tables are already created and so are the api endpoint functions, but they do not work correctly. Create the logic to accurately mark a chapter from the TOC to be marked as completed. Calculate the number of words separately from that to calculate the total reading progress for the book. The reading progress is visible accross many pages in the app, particularly the s3/home-app-user.html page, and the library pages.