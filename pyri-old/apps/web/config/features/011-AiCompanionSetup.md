AI Companion User Profile Setup Page

Static model is: s3/static-model/ai-companion-setup.html

Refer to Claude.md in root project directory for implementation instructions.

Step 3 of the user profile completion. Steps 1 and 2 are Goal Setup and Cognitive Domain Preferences. Already implemented in the s3 folder and are features 009 and 010. This feature should follow the same structure.

Section AI Companion Personality is a list of tags acting like a checkbox list. Create bit flags table analogically to similar tables in the DB and in the previous steps. Retrieve values with ajax call to api. The slider for preferred level of formality should be an integer. Document the meaning of the values in the api.

The section Interaction Style is also a checkbox list. Save as bit flags. Retrieve with ajax call. The AI Proactivity level is also a slider with integer values. Document the range values meanings.

The Learning Support section follows the same structure as the Interaction Style.

The complete setup button should take your profile completion to 100%.

Adjust all url's based on htaccess rules.

Test the page with pupetteer and mysql mcp's. Test the API with curl and mysql mcp.

Add relevant data to the config/db-*.sql files.