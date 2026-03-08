We need to edit the context menu and floating note functionality in the reading-interface.html. Here's what needs to happen. We need to replicate the Readwise Reader functionality 100%. 

Changes to highlight action:
 - Highlights are separate to notes. Notes become a property of the highlight - each note will have a highlight_id
Changes to context menu:
 - X deletes highlight and note - remove the right click context menu with trash icon which deleted highlights until now
Changes to floating notes section:
 - Pressing "Return" saves a note instead of moving cursor to new row. Input is moved to new row on Shift+Enter
 - Empty text deletes the note, but not the highlight
 - Notes have cancel and save buttons

 Fix breaking section styling because of new highlight