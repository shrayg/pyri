We need to add a new module to the reading-interface.html and to api/reading-interface....
Create new reading-interface api endpoints with the following logic. Check the git status and see the newly generated chat service openapi endpoints which you need to use:
 - Use the new "generate objective" chat openapi endpoint to the pyri_chat service - this action will generate a new objective. It should accept an optional message parameter for user input which is then passed as a message to the corresponding chat service endpoint
 - Use the same logic to create an "approve objective" endpoint
 - Use the same logic to create a "complete session" endpoint which is to be used when a user completes a reading session.
 - Use the same logic to create a "summary history" endpoint which is to be used to get the list of the last few reading session summaries
 - Create an objective-list endpoint
 Then use the new endpoints in the newly created section in the frontend.
 Add a new expandable menu to the top toolbar.
 Fill the section with the list of objectives. Make the last uncompleted objective stand out. Make a distinguishment between the completed and incomplete objectives.
 If there is no objective or all are complete, then call the new "generate objective" endpoint. When the new objective is generated, put it in the section with two buttons available - "Does this feel right?" (Approve/Adjust). On click of approve, we call the "approve objective" endpoint. On adjust we show an input alert which sends a new "generate objective" call, this time with the optional message filled with the user input.
 The current active objective is shown on the top-toolbar. When we expand the menu, we see all objectives. Next to that menu we put a "Complete reading session" button (can be an icon to save space). When clicked, we call the "complete session" endpoint. The summary is shown in a modal. This modal can be invoked from the expanded objective list and shows the last few summaries as a list by calling the summary-history endpoint.
 Each api call should invoke a loading indicator as these actions make calls to langgraph and can take time for a response.

 Summary: we're editing src/api by creating new files to server new endpoints.
 then we create openapi specs for those new endpoints
 Then we test these.
 Then we create new reading-interface-module for objectives and create the methods there for the new menu in reading-interface.html

 Do note that this design is only temporary as I'm waiting for the project owner to provide me with the actual design.