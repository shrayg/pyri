# PyriWebSystemApi.LibraryApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**getBookInfo**](LibraryApi.md#getBookInfo) | **GET** /_book-info | Get book information
[**getGutenbergTopics**](LibraryApi.md#getGutenbergTopics) | **GET** /library---gutenberg-topics | Get Gutenberg Topics
[**importGutenbergBook**](LibraryApi.md#importGutenbergBook) | **POST** /library---gutenberg-import | Import a Project Gutenberg book
[**libraryBookRequestPost**](LibraryApi.md#libraryBookRequestPost) | **POST** /library---book-request | Submit a book request
[**libraryDelete**](LibraryApi.md#libraryDelete) | **DELETE** /library--- | Remove a book from the library
[**libraryGenresGet**](LibraryApi.md#libraryGenresGet) | **GET** /library---genres | Get all genres with book counts
[**libraryGet**](LibraryApi.md#libraryGet) | **GET** /library--- | List library books with filtering and pagination
[**libraryPost**](LibraryApi.md#libraryPost) | **POST** /library--- | Add a new book to the library
[**librarySearch**](LibraryApi.md#librarySearch) | **GET** /library---search | Search Library
[**searchGutenbergBooks**](LibraryApi.md#searchGutenbergBooks) | **GET** /library---gutenberg-search | Search Project Gutenberg books



## getBookInfo

> GetBookInfo200Response getBookInfo(action, id)

Get book information

Retrieve detailed information about a specific book

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.LibraryApi();
let action = "action_example"; // String | Action to perform
let id = 56; // Number | Book ID
apiInstance.getBookInfo(action, id).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **action** | **String**| Action to perform | 
 **id** | **Number**| Book ID | 

### Return type

[**GetBookInfo200Response**](GetBookInfo200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json, image/*


## getGutenbergTopics

> GetGutenbergTopics200Response getGutenbergTopics()

Get Gutenberg Topics

Retrieves all active Gutenberg topics organized by category for Select2 dropdown

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.LibraryApi();
apiInstance.getGutenbergTopics().then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters

This endpoint does not need any parameter.

### Return type

[**GetGutenbergTopics200Response**](GetGutenbergTopics200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## importGutenbergBook

> ImportGutenbergBook200Response importGutenbergBook(importGutenbergBookRequest)

Import a Project Gutenberg book

Download and import a book from Project Gutenberg into the user&#39;s library

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.LibraryApi();
let importGutenbergBookRequest = new PyriWebSystemApi.ImportGutenbergBookRequest(); // ImportGutenbergBookRequest | 
apiInstance.importGutenbergBook(importGutenbergBookRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **importGutenbergBookRequest** | [**ImportGutenbergBookRequest**](ImportGutenbergBookRequest.md)|  | 

### Return type

[**ImportGutenbergBook200Response**](ImportGutenbergBook200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json


## libraryBookRequestPost

> LibraryBookRequestPost200Response libraryBookRequestPost(title, author, opts)

Submit a book request

Submit a request for a book to be added to the library

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.LibraryApi();
let title = "title_example"; // String | Requested book title
let author = "author_example"; // String | Requested book author
let opts = {
  'genre': "genre_example", // String | Book genre (optional)
  'isbn': "isbn_example", // String | Book ISBN (optional)
  'notes': "notes_example", // String | Additional notes or comments (optional)
  'reason': "reason_example" // String | Reason for request (optional)
};
apiInstance.libraryBookRequestPost(title, author, opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **title** | **String**| Requested book title | 
 **author** | **String**| Requested book author | 
 **genre** | **String**| Book genre (optional) | [optional] 
 **isbn** | **String**| Book ISBN (optional) | [optional] 
 **notes** | **String**| Additional notes or comments (optional) | [optional] 
 **reason** | **String**| Reason for request (optional) | [optional] 

### Return type

[**LibraryBookRequestPost200Response**](LibraryBookRequestPost200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: multipart/form-data
- **Accept**: application/json


## libraryDelete

> Success libraryDelete(libraryDeleteRequest)

Remove a book from the library

Remove a book from user&#39;s library. Uses action&#x3D;remove parameter.

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.LibraryApi();
let libraryDeleteRequest = new PyriWebSystemApi.LibraryDeleteRequest(); // LibraryDeleteRequest | 
apiInstance.libraryDelete(libraryDeleteRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **libraryDeleteRequest** | [**LibraryDeleteRequest**](LibraryDeleteRequest.md)|  | 

### Return type

[**Success**](Success.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json


## libraryGenresGet

> LibraryGenresGet200Response libraryGenresGet()

Get all genres with book counts

Retrieve all available genres along with the count of books in each genre

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.LibraryApi();
apiInstance.libraryGenresGet().then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters

This endpoint does not need any parameter.

### Return type

[**LibraryGenresGet200Response**](LibraryGenresGet200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## libraryGet

> LibraryGet200Response libraryGet(action, opts)

List library books with filtering and pagination

Retrieve books from user&#39;s library with support for filtering by type, genre, author, rating and sorting. Uses action&#x3D;list parameter.

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.LibraryApi();
let action = "action_example"; // String | Action to perform - use 'list' for book listing
let opts = {
  'page': 1, // Number | Page number for pagination
  'limit': 8, // Number | Items per page
  'type': "type_example", // String | Filter by single content type
  'types': "book,article,pdf", // String | Multiple types as comma-separated string for checkbox filtering
  'genre': "Fiction,Science Fiction", // String | Filter by genre (can be comma-separated for multiple genres)
  'author': "author_example", // String | Filter by author
  'rating': 3.4, // Number | Minimum rating filter
  'sort': "'added_date'", // String | Sort field
  'order': "'desc'" // String | Sort order
};
apiInstance.libraryGet(action, opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **action** | **String**| Action to perform - use &#39;list&#39; for book listing | 
 **page** | **Number**| Page number for pagination | [optional] [default to 1]
 **limit** | **Number**| Items per page | [optional] [default to 8]
 **type** | **String**| Filter by single content type | [optional] 
 **types** | **String**| Multiple types as comma-separated string for checkbox filtering | [optional] 
 **genre** | **String**| Filter by genre (can be comma-separated for multiple genres) | [optional] 
 **author** | **String**| Filter by author | [optional] 
 **rating** | **Number**| Minimum rating filter | [optional] 
 **sort** | **String**| Sort field | [optional] [default to &#39;added_date&#39;]
 **order** | **String**| Sort order | [optional] [default to &#39;desc&#39;]

### Return type

[**LibraryGet200Response**](LibraryGet200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## libraryPost

> Success libraryPost(libraryPostRequest)

Add a new book to the library

Add a book to user&#39;s library. Uses action&#x3D;add parameter.

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.LibraryApi();
let libraryPostRequest = new PyriWebSystemApi.LibraryPostRequest(); // LibraryPostRequest | 
apiInstance.libraryPost(libraryPostRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **libraryPostRequest** | [**LibraryPostRequest**](LibraryPostRequest.md)|  | 

### Return type

[**Success**](Success.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json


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

let apiInstance = new PyriWebSystemApi.LibraryApi();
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


## searchGutenbergBooks

> SearchGutenbergBooks200Response searchGutenbergBooks(opts)

Search Project Gutenberg books

Search for books in the Project Gutenberg catalog with various filters

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.LibraryApi();
let opts = {
  'title': "title_example", // String | Book title to search for
  'author': "author_example", // String | Author name to search for
  'subject': "subject_example", // String | Subject or topic to search for
  'language': "'en'" // String | Language filter
};
apiInstance.searchGutenbergBooks(opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **title** | **String**| Book title to search for | [optional] 
 **author** | **String**| Author name to search for | [optional] 
 **subject** | **String**| Subject or topic to search for | [optional] 
 **language** | **String**| Language filter | [optional] [default to &#39;en&#39;]

### Return type

[**SearchGutenbergBooks200Response**](SearchGutenbergBooks200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json

