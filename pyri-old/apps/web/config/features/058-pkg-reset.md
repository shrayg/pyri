add a section in the option tab in the knowledge graph html which has a button that Resets the knowledge graph.
The button opens a bootstrap confirmation modal. If the user confirms, it sends a backend request to an endpoint which then
 calls DELETE /api/v1/users/{user_id} of the persona app.
 It should be very clear to a user that the consequence is a removal of the whole graph, so we need very strict confirmation that this is what the user wants.
 Write a status report in this folder in the end similarly to the rest of the features.