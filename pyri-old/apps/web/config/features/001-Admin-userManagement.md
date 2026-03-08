Admin User Management

Corresponding static HTML file is @/s3/static-model/admin-user-management.html

This feature lists all user accounts from the database. 
There is a pagination component at the bottom of the users table. Pagination should be impplemented as a GET parameter.
Above the table, filtering is present. There should be an Ajax request after the user typed 2 or more characters with 150ms delay after the user typed the last character into the "Search users by name or email" input box. The table element should be automatically reloaded and filtered dynamically without page reloading.
The suspend button should trigger the modal confirmation with appropriate icon from the Modernize design-template in the @design-template folder. Implement this action as Ajax and in case of success update the status for that single row in the table. Once the user is suspended, the button shoud turn into Reactivate button. Then also implement the opposite action with another Ajax - reactivate user when clicking on that button by showing the appropriate confirmation modal from the design-template.
The view button should be a link to a profile user page.
The promote button should open an action sheet to change the user type based on the types available in the All Roles select dropdown.
The view user activity audit log should also be a link to a page where user activity is tracked.
Add sorting to the columns of the table. Default sorting by id, with the newest showing first on page 1.
When sorting, it should make an ajax request to order by the particular column. When updating a user using the buttons, make sure that after the update, the table is at a page where that user is shown.
