# PyriWebSystemApi.ChatApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**getChatHistory**](ChatApi.md#getChatHistory) | **GET** /_chat | Get conversation history



## getChatHistory

> GetChatHistory200Response getChatHistory(action, key)

Get conversation history

Retrieve conversation history for a given conversation key (supports book_123, writing_456, or general format)

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.ChatApi();
let action = "action_example"; // String | Action to perform (must be 'get_history')
let key = "key_example"; // String | Conversation key (e.g., 'book_123' or 'writing_456')
apiInstance.getChatHistory(action, key).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **action** | **String**| Action to perform (must be &#39;get_history&#39;) | 
 **key** | **String**| Conversation key (e.g., &#39;book_123&#39; or &#39;writing_456&#39;) | 

### Return type

[**GetChatHistory200Response**](GetChatHistory200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json

