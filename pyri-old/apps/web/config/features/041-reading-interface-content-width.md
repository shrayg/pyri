the scroll bar for the book should be in the middle pane instead of to the right of the notes scroll bar.  Please refer to Readwise implementation.

To do this - when toggling the visibility of the right pane, also toggle the width of the book content container.
Test with puppeteer on http://localhost/reading-interface?book_id=15#.
The solution should only change a couple of rows in the UIManager or NotesManager (or whichever module where note pane toggling is happening)

We also need to move the scrolling from the body to the book content, so that it doesn't interfere with the scrolling of the right pane

Make sure you also fix the infinite scrolling as well which preloads chapters.