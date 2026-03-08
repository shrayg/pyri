Settings AI Companion Page

Static model for reference is in @s3/static-model/settings-AI-companion.html

Create an html page in @s3 analogically to the rest of the pages in that folder. change the AI in the static page to ai (lower case). 
Create all API endpoints. Add necessary columns to the database either in existing tables, or create new ones if more appropriate based on mysql best practices.
The page has segments on top. AI Companion is the active segment for this page. The rest of the segment buttons link to other user settings pages. Profile and Notification are already implemented so put the correct links.
The first section of the page is Interaction Style. There is an info tooltip at the end of the header, visible on hover. The interaction style dropdown values should be retrieved with an ajax call from the api endpoint, where they should be selected from the database.
The next section is Proactivity level. It has a radio button list which again should be retrieved with an api call to the database table with the values.
Next is Specialty Knowledge Areas. It is a checkbox list. These settings should again be acquired from the database. Store them as bit flags.
Make the Cancel and Save Changes buttons act the same way as they do in the other two settings- pages.
Create DDL's and sample data in @db-ddl.sql and @db-initial-data.sql
After that execute in the database.
Refer to Claude.md for naming of files.
Test with mcp's as described in Claude.md.
Refer to .htaccess and configuration for building links.