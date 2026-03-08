# PyriWebSystemApi.ReadingApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**pyriBookDetailGet**](ReadingApi.md#pyriBookDetailGet) | **GET** /pyri-book-detail--- | Get detailed book information with user progress
[**pyriBookDetailImportAnnotations**](ReadingApi.md#pyriBookDetailImportAnnotations) | **POST** /pyri-book-detail--- | Import Google Play Books annotations
[**readingInterfaceGet**](ReadingApi.md#readingInterfaceGet) | **GET** /reading-interface--- | Reading Interface Operations
[**readingInterfacePost**](ReadingApi.md#readingInterfacePost) | **POST** /reading-interface--- | Reading Interface Updates



## pyriBookDetailGet

> PyriBookDetailGet200Response pyriBookDetailGet(bookId, opts)

Get detailed book information with user progress

Retrieve comprehensive book details including reading progress, notes, highlights, derived summaries, and metadata for a specific book. User must have access to the book.

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';

let apiInstance = new PyriWebSystemApi.ReadingApi();
let bookId = 16; // Number | ID of the book to retrieve details for
let opts = {
  'notesLimit': 6, // Number | Maximum number of permanent notes to return (default: 6)
  'showAllNotes': "false", // String | Whether to show all permanent notes (overrides notes_limit)
  'action': "get_import_status", // String | Optional action to perform. Use 'get_import_status' to check annotation import status.
  'importId': 42 // Number | Import ID to check status for. Required when action is 'get_import_status'.
};
apiInstance.pyriBookDetailGet(bookId, opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **bookId** | **Number**| ID of the book to retrieve details for | 
 **notesLimit** | **Number**| Maximum number of permanent notes to return (default: 6) | [optional] 
 **showAllNotes** | **String**| Whether to show all permanent notes (overrides notes_limit) | [optional] 
 **action** | **String**| Optional action to perform. Use &#39;get_import_status&#39; to check annotation import status. | [optional] 
 **importId** | **Number**| Import ID to check status for. Required when action is &#39;get_import_status&#39;. | [optional] 

### Return type

[**PyriBookDetailGet200Response**](PyriBookDetailGet200Response.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## pyriBookDetailImportAnnotations

> PyriBookDetailImportAnnotations200Response pyriBookDetailImportAnnotations(action, bookId, fileContent, opts)

Import Google Play Books annotations

Import annotations from Google Play Books markdown export files. Annotations are matched against book content using fuzzy text matching with performance protections to prevent server crashes.

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';

let apiInstance = new PyriWebSystemApi.ReadingApi();
let action = "action_example"; // String | The action to perform
let bookId = 56; // Number | The ID of the book to import annotations for
let fileContent = "fileContent_example"; // String | The content of the Google Play Books markdown export file (max 10MB)
let opts = {
  'fileName': "fileName_example", // String | Original filename for logging purposes
  'sourceType': "sourceType_example", // String | The source type of the annotations
  'replaceHighlights': true // Boolean | Whether to replace existing highlights (true) or keep them (false)
};
apiInstance.pyriBookDetailImportAnnotations(action, bookId, fileContent, opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **action** | **String**| The action to perform | 
 **bookId** | **Number**| The ID of the book to import annotations for | 
 **fileContent** | **String**| The content of the Google Play Books markdown export file (max 10MB) | 
 **fileName** | **String**| Original filename for logging purposes | [optional] 
 **sourceType** | **String**| The source type of the annotations | [optional] 
 **replaceHighlights** | **Boolean**| Whether to replace existing highlights (true) or keep them (false) | [optional] 

### Return type

[**PyriBookDetailImportAnnotations200Response**](PyriBookDetailImportAnnotations200Response.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: application/x-www-form-urlencoded
- **Accept**: application/json


## readingInterfaceGet

> ReadingInterfaceGet200Response readingInterfaceGet(action, bookId, opts)

Reading Interface Operations

Handles various reading interface operations including book info, content, TOC, progress, and notes

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.ReadingApi();
let action = "action_example"; // String | Action to perform
let bookId = 56; // Number | Book ID
let opts = {
  'chapter': 56, // Number | Chapter number (required for get_chapter_content)
  'q': "q_example", // String | Search query (required for search_content)
  'searchType': "'mixed'" // String | Search type (for search_content)
};
apiInstance.readingInterfaceGet(action, bookId, opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **action** | **String**| Action to perform | 
 **bookId** | **Number**| Book ID | 
 **chapter** | **Number**| Chapter number (required for get_chapter_content) | [optional] 
 **q** | **String**| Search query (required for search_content) | [optional] 
 **searchType** | **String**| Search type (for search_content) | [optional] [default to &#39;mixed&#39;]

### Return type

[**ReadingInterfaceGet200Response**](ReadingInterfaceGet200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## readingInterfacePost

> Success readingInterfacePost(action, readingInterfacePostRequest)

Reading Interface Updates

Handle reading interface updates like progress tracking and note operations

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.ReadingApi();
let action = "action_example"; // String | Action to perform
let readingInterfacePostRequest = new PyriWebSystemApi.ReadingInterfacePostRequest(); // ReadingInterfacePostRequest | Request data varies by action type
apiInstance.readingInterfacePost(action, readingInterfacePostRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **action** | **String**| Action to perform | 
 **readingInterfacePostRequest** | [**ReadingInterfacePostRequest**](ReadingInterfacePostRequest.md)| Request data varies by action type | 

### Return type

[**Success**](Success.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json

