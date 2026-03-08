# PyriWebSystemApi.ResearchCreatorApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**deleteWritingProject**](ResearchCreatorApi.md#deleteWritingProject) | **DELETE** /research-creator---writing-projects | Delete a writing project
[**getWritingProjects**](ResearchCreatorApi.md#getWritingProjects) | **GET** /research-creator---writing-projects | Get writing projects



## deleteWritingProject

> DeleteWritingProject200Response deleteWritingProject(action, projectId)

Delete a writing project

Permanently deletes a writing project and all its associated data

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.ResearchCreatorApi();
let action = "'delete'"; // String | Action to perform
let projectId = 1; // Number | ID of the project to delete
apiInstance.deleteWritingProject(action, projectId).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **action** | **String**| Action to perform | [default to &#39;delete&#39;]
 **projectId** | **Number**| ID of the project to delete | 

### Return type

[**DeleteWritingProject200Response**](DeleteWritingProject200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## getWritingProjects

> GetWritingProjects200Response getWritingProjects(opts)

Get writing projects

Retrieves writing projects for the authenticated user with filtering and sorting options

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.ResearchCreatorApi();
let opts = {
  'action': "'list'", // String | Action to perform
  'status': "'all'", // String | Filter by project status
  'sortBy': "'updated_at'", // String | Field to sort by
  'sortOrder': "'DESC'", // String | Sort order
  'limit': 50, // Number | Number of results to return (max 100)
  'offset': 0, // Number | Number of results to skip
  'search': "search_example" // String | Search term for title, description, or content
};
apiInstance.getWritingProjects(opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **action** | **String**| Action to perform | [optional] [default to &#39;list&#39;]
 **status** | **String**| Filter by project status | [optional] [default to &#39;all&#39;]
 **sortBy** | **String**| Field to sort by | [optional] [default to &#39;updated_at&#39;]
 **sortOrder** | **String**| Sort order | [optional] [default to &#39;DESC&#39;]
 **limit** | **Number**| Number of results to return (max 100) | [optional] [default to 50]
 **offset** | **Number**| Number of results to skip | [optional] [default to 0]
 **search** | **String**| Search term for title, description, or content | [optional] 

### Return type

[**GetWritingProjects200Response**](GetWritingProjects200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json

