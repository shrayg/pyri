Personal Goal Setup Page

Static Model: /s3/static-model/personal-goal-setup.html

This page is part of the Personal Profile Completion Setup. This is the first step.

On it we see a header which shows the user's avatar, and a greeting. "Welcome to Pyri, <First Name>!". This information is retrieved from the API using the session info.

The progress bar is static since this is step 1 of 3.

Look at the current Database structure to decide whether to create new tables or add columns to existing ones.

The first section is Reading Goals. The dropdown values are retrived with an ajax call from the api. They are constants in the API. Create a DB table for them as well. The same goes for the Time Period. The target changes dynamically depending on your choices in the first two select tags. The target should only allow realistic values. The typical reading pace should be set as an integer in the database, and in the API should be well documented what 0 means and what the max value means.

The next section is the writing goals. The same logic about dropdowns applies - retrieved with an API from the database. Realistic values for the target. Integer for the prompts with documentation about the meaning of the integers in the api endpoint.

The Intellectual Domains sections can be approached as a checkbox list. The tags can be selected or deselected. The names and status should be retrieved via an ajax call as well and should be retrieved from a table. Each user gets as default domains the one listed, but also has the ability to add a custom domain via the input below the tags. Default ones cannot be removed, but custom domains can be removed with a click on an x in the tag and a confirmation modal. Domain names should be limited to a reasonable amount of characters.

Each input should have both client side and server side validation.

Clicking on skip for now takes you back to the user home-new-user page.
Clicking on next submits the form and if successful takes you to the next page. If there are form errors, the page shows the error and scrolls to it.

This page is part of the user's profile completion. In the user profile dropdown it shows profile completion percentage in this and other pages in the /s3 directory. Make sure that completing this page changes dynamically the percentage of profile completion so it displays correctly on all pages. For example if there are 3 pages for profile completion, after completing this one, the completion percentage will be 34%. Make the profile completion number of steps a global constant in the user profile api endpoint.

Use the design-template to add modals, input error fields, and other necessary ui elements.

DB modifications and procution ready data should be written in the db-ddl.sql. Sample data for testing should be added to db-initial-data.sql.

Apply the test instructions from claude.md. Change links based on .htaccess rules.
