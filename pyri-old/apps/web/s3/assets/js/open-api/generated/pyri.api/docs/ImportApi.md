# PyriWebSystemApi.ImportApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**pyriBookDetailImportAnnotations**](ImportApi.md#pyriBookDetailImportAnnotations) | **POST** /pyri-book-detail--- | Import Google Play Books annotations



## pyriBookDetailImportAnnotations

> PyriBookDetailImportAnnotations200Response pyriBookDetailImportAnnotations(action, bookId, fileContent, opts)

Import Google Play Books annotations

Import annotations from Google Play Books markdown export files. Annotations are matched against book content using fuzzy text matching with performance protections to prevent server crashes.

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';

let apiInstance = new PyriWebSystemApi.ImportApi();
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

