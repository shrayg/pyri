User Profile Settings

Corresponding static HTML file is @/s3/static-model/settings-user-profile-preferences.html

This page shows the user profile information. It's part of the settings section of the website. This is why there are segments at the top and the Profile one is active.
There is a card section in which you can see your profile picture and upload it according to the rules, and restrictions. The profile picture has a circular frame.
After you select a picture to upload using the "Upload" button, it either shows you an alert that the file is not valid (wrong type or size), or it shows you a modal to reposition and zoom to fit the frame, and then confirm. The avatars are stored in a folder. The path to them is a column in the user table. They are loaded on the page using an ajax call to the api.
After that there is a change password row. This can only be used, if you have registered without using SSO. Otherwise you can show just an info card that reminds the use which SSO account is used for this site. Password changes can be done via an Ajax call to the user_profile endpoint in the api. Put strong password requirements. Show input errors or warnings based on the design-template on each keystroke.
The personal details section has user information. Retrieve list of locations from the api. Omit the Store Name and Currency rows for now in the newly created html. Create a new table for the personal address details other than the name and e-mail.
The cognitive priorities section shows user preferences regarding site usage. Save those names as constants in the PHP API endpoint, and in the database store in a column in a new table for user preferences as a bit flag number. You can also create a static table with all the flags and their bit values. For example 1 means remembering 3 means Remembering and Applying, 5 means remembering and Evaluating, etc.
The next section is for Data Export. It should call an ajax request to retrieve the relevant user data and return a response in the format chosen by the user. Much of this data is not yet implemented, so the api endpoint can return a mock response for now.
Clicking cancel will return a user to their home page. Clicking Save Changes will call an ajax to submit the form. The API endpoint should create a server side validation of all inputs and return any input errors in the response. Then the page should be automatically scrolled to the first error which should be shown near the input (refer to the design-template). If the changes are successful, implement a typical UX action for this type of page that has multiple related pages as segments.
Create necessary tables, add to DDL, add sample data.
The form with user details should be saved with an ajax to the page endpoint. The data export should be done in a separate endpoint for this page.
Perform both client side, and server side validation for all forms. User Id should be retrieved from the session and not passed as a parameter so that it's impossible to update another user.
Test with puppeteer mcp afterwards.
Use the mysql mcp for table manipulations. After creating the DDL and Sample Data run the queries in the database to actually perform the DB changes.
Use the filesystem mcp for structuring the files.
Run all