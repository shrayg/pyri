Create a page where we can check the performance metrics of AI
Use static model @s3/static-model/admin-AI-performance-metrics.html
Data should be retrieved via an ajax call to a specific endpoint. Follow the naming convention in CLAUDE.md
Create the necessary database tables to retrieve the data. The endpoint should not include logic to actually calculate the data. This will be done via a script and a cron job. Add a stub of the script in the console folder.
So the endpoint to get AI-performance-metrics should receive the data from flat tables which have the necessary data to fill the columns on the page without the logic to actually calculate them which will be in the script.
The period filtering should be done via a get ajax request as well. Create openapi annotations in the endpoint, generate client files using codegen and use this to call the requests

Leave out the "Training Need Signals" section for now.

Implement the reusable partial sections for the profile and left pane.