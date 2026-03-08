I have a lot of gremlins in the EventManager with highlight and note creation in particular.
Devise a plan to test and fix the following issues. Make sure all fixes are tested on mobile and web with puppeteer.

Here are some of the issues in the console:

Error creating immediate highlight: 
Object { error: Error }
​
error: Error: Parser is unable to parse the response
​
EventManager.js:677:21

Happens when I click on "Add Note", after creating a highlight
---------------------------
Related to same issue.
Highlight deleted successfully. Deleted note IDs: 
Array [ 73985 ]
NotesManager.js:3132:25
Highlight deleted successfully. Deleted note IDs: 
Array [ 73986 ]

Duplicate highlights created at the same place when I select a text.
----------------------
Related error:
Error creating immediate highlight: 
Object { error: Error }
EventManager.js:677:21
----------------------
Error changing note color: 
Object { status: 400, statusText: "Bad Request", body: {…}, response: {…}, error: Error }
NotesManager.js:3041:21
    changeNoteColor http://localhost:8080/assets/js/reading-interface-modules/NotesManager.js:3041
    createColorSelector http://localhost:8080/assets/js/reading-interface-modules/NotesManager.js:2894
    (Async: EventListener.handleEvent)
    createColorSelector http://localhost:8080/assets/js/reading-interface-modules/NotesManager.js:2879
    createColorSelector http://localhost:8080/assets/js/reading-interface-modules/NotesManager.js:2858
-----------------------
Test with puppeteer to select a text, and add a note - check the console, then the database to see if we have the error and duplicate highlights. Restore and fix again if error persists.