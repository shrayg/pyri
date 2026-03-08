# PyriWebSystemApi.MediaApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**bookMediaGet**](MediaApi.md#bookMediaGet) | **GET** /book-media | Serve book media files (covers and content images)



## bookMediaGet

> File bookMediaGet(bookId, opts)

Serve book media files (covers and content images)

Secure endpoint for serving book covers and EPUB content images with proper access control

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.MediaApi();
let bookId = 56; // Number | Book ID
let opts = {
  'type': "'cover'", // String | Media type to serve
  'file': "file_example" // String | File name (required for content type)
};
apiInstance.bookMediaGet(bookId, opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **bookId** | **Number**| Book ID | 
 **type** | **String**| Media type to serve | [optional] [default to &#39;cover&#39;]
 **file** | **String**| File name (required for content type) | [optional] 

### Return type

**File**

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: image/jpeg, image/png, image/gif, application/json

