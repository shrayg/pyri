Create a support ticket management interface

Use the @s3/static-model/admin-support-ticket-management.html

Create a PHP Model Class in the components folder to create and manage tickets. Create a database table for that model. Find out the necessary columns from the static model page.

Actions in the static model page for filtering, searching, and pagination should be implemented via get requests to an api endpoint.

Clicking on the Assign button should open an action sheet modal where you can select from the admin users (based on the role in the users table). Assigning a ticket triggers a post request to assign that ticket to that user.

Create the endpoint and actions. Create and/or alter database tables using a migration.

The ticket detail section information is retrieved via a get request which is triggered when a user clicks on the View button. Before that there should be an info card telling you to click on a view button in the table.

Updates to the ticket status and data, replies, and internal notes are submitted via a post request.

Create OpenApi annotations in the endpoint, generated client files to create the requests.

Make use of reusable partial views for the menus.

In the library page, the " Tell the admin which book you need - Send Email " section has to be redone to instead open a modal with a form and create a ticket instead. Once you create that, use the functionality to test the ticketing system with puppeteer.