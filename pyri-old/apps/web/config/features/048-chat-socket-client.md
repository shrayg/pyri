Add socket.io client to the frontend js assets. Create a client which connects via jwt token:
// Connect with JWT token
const socket = io('http://your-socket-server', {
  auth: {
    token: yourJWTToken
  }
});

We have to be able to reuse the socket object in other modules such as the EventManager and NotesManager. Example:

// Listen for events
socket.on('chat:thought_capture', (data) => {
  // Make API request to fetch updated chat history
  //Display inline prompt
  showInlineChatPrompt(data)
  await chatApi.getChatHistory('get_history', this.conversationKey);
});


The socker server is on the same address as the chat microservice - which means - port 3000 internally in the docker containers, and 3005 externally (see docker compose configuration). So we need the same logic as is used with port 8080 for the backend api to be used with the socker server on port 3005, to assist development and testing. See auth-config.js for info, and config files in backend to create a simple and reliable config for the socket server.

