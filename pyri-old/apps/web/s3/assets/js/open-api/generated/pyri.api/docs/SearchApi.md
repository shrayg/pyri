# PyriWebSystemApi.SearchApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**librarySearch**](SearchApi.md#librarySearch) | **GET** /library---search | Search Library



## librarySearch

> LibrarySearch200Response librarySearch(opts)

Search Library

Search for books in the library using various criteria

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.SearchApi();
let opts = {
  'action': "'search'", // String | Action to perform
  'q': "q_example", // String | Search query
  'searchType': "'mixed'", // String | Search type
  'bookIds': "bookIds_example", // String | Comma-separated list of book IDs to search within
  'type': "'all'", // String | Type filter
  'types': "types_example", // String | Multiple types filter (comma-separated)
  'genre': "genre_example", // String | Filter by genre
  'author': "author_example", // String | Filter by author
  'rating': 3.4, // Number | Minimum rating filter
  'format': "format_example", // String | Format filter
  'sort': "'upload_date'", // String | Sort by field
  'dir': "'DESC'", // String | Sort direction
  'page': 1, // Number | Page number
  'limit': 8 // Number | Results per page
};
apiInstance.librarySearch(opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **action** | **String**| Action to perform | [optional] [default to &#39;search&#39;]
 **q** | **String**| Search query | [optional] 
 **searchType** | **String**| Search type | [optional] [default to &#39;mixed&#39;]
 **bookIds** | **String**| Comma-separated list of book IDs to search within | [optional] 
 **type** | **String**| Type filter | [optional] [default to &#39;all&#39;]
 **types** | **String**| Multiple types filter (comma-separated) | [optional] 
 **genre** | **String**| Filter by genre | [optional] 
 **author** | **String**| Filter by author | [optional] 
 **rating** | **Number**| Minimum rating filter | [optional] 
 **format** | **String**| Format filter | [optional] 
 **sort** | **String**| Sort by field | [optional] [default to &#39;upload_date&#39;]
 **dir** | **String**| Sort direction | [optional] [default to &#39;DESC&#39;]
 **page** | **Number**| Page number | [optional] [default to 1]
 **limit** | **Number**| Results per page | [optional] [default to 8]

### Return type

[**LibrarySearch200Response**](LibrarySearch200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json

