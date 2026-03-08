User Notification Settings

Corresponging static html file: @s3/static-model/settings-notification.html

This page allows the user to change settings about notifications they will receive. Reminders will be received by e-mail on the e-mail of the user. Check existing database structure. You can alter an existing table which has other user settings to add necessary settings columns for this feature. Change its name to a more general one if more necessary and edit current endpoint files to reflect those changes.
The top of the page has segments, the Notification segment will be active when on this page, the rest will link to other settings pages. The Profile page is already created, the rest - not yet.
After that we have a section for Reading Reminders. If the toggle is active - the user has allowed the app to send him e-mail reminders. There is a couple of inputs with the reminder frequency and the time of the e-mail. The Reminder frequency should be retrieved via an ajax. The available values should be constants in the api endpoint. Also add them to a table in the database so they can be used for reports or other queries. After that we have a checkbox list with days of the week to get reminders. Store these as bit flags setting, with Mon being bit 1, Tuesday - 2, Wednesday - 4, etc. Add them as constants in the endpoint, and as a table in the database.
The next section is reflection prompts. Desire to receive those is chosen through the toggle switch at the end of the heading. Call an ajax to get the current values. Store them in the user settings table. Prompt frequency is a radio button list. Store the values as integers in the database in user settings. Then add name constants in the endpoint, and add a table in the database as well with key value pairs. For the prompt types checkbox list, use bit values, analogically to the days of the week in the Reading Reminders. The Delivery Time is a time input.

Then we have Insight Connection Opportunities section. It will be sent with the Daily Digest on your e-mail. For the Connection Threshold dropdown, store an integer in the settings, and add constants to describe the meaning of the values, analogically to the Prompt Frequency.

Clicking cancel will return a user to their home page. Clicking Save Changes will call an ajax to submit the form. Use client side validation first on all inputs. The API endpoint should create a server side validation of all inputs and return any input errors in the response. Then the page should be automatically scrolled to the first error which should be shown near the input (refer to the design-template). If the changes are successful, implement a typical UX action for this type of page that has multiple related pages as segments.
Create necessary tables, add to DDL, add sample data. After creating the DDL, and sample data sql, run them in the DB.
The form is saved with an ajax to the page endpoint.
Test page, forms, validation, and db structure in the end.
