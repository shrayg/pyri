Create a visual representation of system logs and UI to run console scripts.

Use s3/static-model/admin-system-logs-monitoring.html for the design

Retrieve necessary information via a get request to a new endpoint you need to create based on the specs written in CLAUDE.md
The endpoint should parse the log files into JSON objects so that they can be parsed to create the table in the html file. Clicking on the View button for an error should open a context around the error in the log file. The period filter should be applied via a get request as well.

In order to make this usable, we need to add log rotation to our logging logic so that files do not become huge. Find a suitable package to retrieve the System Load Averages data. Something like munin but which can be retrieved by our php backend and parsed into the expected data format.
For the response time data - create stubs for now as we have not decided on the exact metrics we'll use to measure that.

For the Job Health Status part - craete a log table in the database for all our php scripts in the console folder and when they are ran add an entry in the table. in the endpoint - create actions to run the scripts from the ui. 

Update the page data every 30 seconds.

Implement the reusable partial sections for the profile and left pane.