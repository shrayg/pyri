Implement a FAB button on all pages of the app Except the writing interface and the reading interface which have their own chat. Here's the design:
<button class="btn btn-primary btn-pyri p-0 btn-lg rounded-circle position-fixed btn-bottom-modal d-flex align-items-center justify-content-center" data-bs-toggle="modal" data-bs-target="#chatModal" aria-label="Create new note">
        <img src="../assets/images/logos/pyri-symbol-white.png" width="24px" alt="Pyri">
    </button>
You can find it in: /s3/static-model/global-search.html

When you click on the button, it opens a modal with the chat history, and send input. Use puppeteer to access the static-model-page, and click on the chat button to see the modal, and then use the apply the proper modal styling:

<div class="modal fade show" id="chatModal" tabindex="-1" aria-labelledby="chatModalLabel" style="display: block;" aria-modal="true" role="dialog">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
          <!-- Modal Header -->
          <div class="modal-header">
            <img src="../assets/images/icons/chatbot-0.png" width="30px" alt="Chatbot">
            <h5 class="modal-title text-pyri-blue ms-2" id="chatModalLabel">Chat with Pyri</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          
          <!-- Modal Body -->
          <div class="modal-body p-0">
            <div class="chat-modal-container">
              <!-- Chat Messages -->
              <div class="chat-modal-messages d-flex gap-3" id="chatModalMessages">
                <!-- Welcome message -->
                <div class="chat-message ai-message">
                  <div class="message-content">
                    <div class="message-bubble">
                      Hi! I'm Pyri, your AI reading companion. How can I help you?
                    </div>
                    <div class="message-time">Just now</div>
                  </div>
                </div>
              </div>
              
              <!-- Chat Input -->
              <div class="chat-modal-input">
                <div class="pyri-input-container">
                    <input type="text" class="pyri-message-input" id="chatModalInput" placeholder="Ask me anything...">
                    <button class="pyri-input-btn" title="Voice input">
                        <i class="ti ti-microphone"></i>
                    </button>
                </div>

                <div class="chat-suggestions mt-3">
                    <button class="btn btn-sm btn-outline-secondary suggestion-btn font-12 d-flex align-items-center">
                        <i class="ti ti-bubble-text small me-1"></i> Save as thought
                    </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
  </div>

  Apply necessary changes to the _chat.php api endpoint, update the openapi documentation. This chat is a general chat, not attributed to a book or writing.
  Call the chat microservice endpoint chat/general/send and chat/general/history for requests to fill the modal. chat history should be preloaded in a non-blocking way before opening the modal.

  Devise a plan, implement, test.

  You can use the already existing chats in reading-interface and writing-interface for reference.

  Make the page description in a json ld format which uses schema.org format in the html files. extract that and send it to the api/_chat

  Convert the modal to actually be a fab menu chat. when I click on the fab button open a chat window next to it (like fb messenger, or other chat/help agent chat windows)