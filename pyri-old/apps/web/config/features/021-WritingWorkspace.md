Writing Workspace Page where users write papers.

Static model: /s3/static-model/writing-workspace.html

This is the place where users can write papers based on their readings in order to improve their knowledge on the topics they have read about.

The page is structured with a top toolbar with links to the homepage, a toggle button to collapse the left pane, and a toggle button to collapse the right pane.

The left pane has the document's structure. In an empty document, it will be empty, and as we add paragraphs, the structure will be added automatically by an AI agent depending on the type of text being written - article, academic paper, research, essay, etc.

The center pane has a document toolbar. This toolbar has a dropdown with some options to be determined called "Pyri Pages Inventory". It then has other options which are Undo, Redo, And Delete options. The undo and redo buttons interact with the actual writing space. The delete button shows an alert toolbar asking you whether you want to delete your writing. This should be a soft delete in the database, so add the necessary columns deleted_at to the tables which will be affected after a delete of a writing_project. Deletion is done via a post ajax request which then redirects you back to the research creator page.

Find a wisywig editor on github which is easily configurable so that we can integrate into the design without changes to the design

The actual writing section is similar to a word document or more accurately - to a wordpress writing page. It will allow you to write text in it and format it.