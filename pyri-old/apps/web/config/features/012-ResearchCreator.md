This feature shows the Research Project Creator page

static model is found in: s3/static-model/research-creator.html

The page has a toolbar similar to the one found in the user home page. Reuse the profile menu partial.
The first section shows a list of templates for writing. Retrieve them with an ajax call. In the API get the data from the database. Store templates and descriptions in a table. Each template card has a title, a chip which shows the main purpose of this template, a short description, a usual timeline for writing such a project, and a select button, which makes the card active. This list is essentially a radio button list. So depending on the selected template, a setting is saved for this user's project. The last card is a button to let you create your own template. Create a form to create a custom template. Base it on the features present in the static file: s3/static-model/writing-workspace.html. This means you need to be able to add a document section, with a description of what each part of the text is about: title of the part, and short description (check the outline tab in the left menu). Make this endpoint global for many pages (refer to /Claude.md for info on naming). Custom templates are for the user only. Reflect that in the DB structure. Open the form as a modal. Design it using the /design-template folder design. Create client side and server side validation before saving. After saving, the created template is added to the card list, and selected as the default one to be used for the project. The Custom Template button is pushed to still be the last card on the list.

The next section is the Project Details. It is a form. Limit the title to a sensible number of characters, and so do the description. Be lenient in terms of extra length, but nothing crazy. The research domains are a checkbox list. Save as bit flags. Retrieve possible values with an ajax call to the database. Check current database structure for example bit flags tables, and follow the same format. The priority level should also be retrieved from a table in the database using an ajax call to the api. The same goes for the visibility.

The last section is the AI Research Assistant. It is a list of toggle buttons. Think of it as a checkbox list. Create a bit flag table in the database and save the settings as user writing preferences in a column using bit flags.

All user preferences for writing a project should be saved in a single table.

Add a DDL, Initial data for the bit flag tables, and Test user projects.

The Cancel button takes you back to the home-app-user page. The save as draft saves the form as a draft, and keeps you on the same page. The Create Project takes you to the writing-workspace page (not yet implemented). On submitting the form, a client side, and a server side validation is completed.

If you enter the page, to continue working on a draft, this means that we need an api call to retrieve the current preferences for that draft. So on page load check if this is a new project or a draft, and if it's a draft - load the form values and update the form to the saved state. Once a draft is saved with the Create Project button, deactivate the flag status in the database.

You cannot update a project, which is not a draft from this page. There will be a different page for that.

Refer to /Claude.md before starting!

Test the DDL's, The Initial Data, The test data using the Mysql MCP. Then test the whole form using puppeteer mcp, the modal for custom templates, create a custom template. Validate card positions are correct. Check the data coming from ajax for the initial values of Research Domains and AI Research Assistant sections. Then save as draft, check if opening the same draft will load into the last saved state. Update the project with different values. Check them again. Then save project, check if values in the database are correct.