# PyriWebSystemApi.WritingWorkspaceApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**autoSaveWritingWorkspaceProject**](WritingWorkspaceApi.md#autoSaveWritingWorkspaceProject) | **POST** /writing-workspace---autosave | Auto-save writing project content
[**deleteOutlineItem**](WritingWorkspaceApi.md#deleteOutlineItem) | **DELETE** /writing-workspace---outline | Delete outline item
[**deleteWritingWorkspaceProject**](WritingWorkspaceApi.md#deleteWritingWorkspaceProject) | **DELETE** /writing-workspace---content | Delete writing project
[**getProjectOutline**](WritingWorkspaceApi.md#getProjectOutline) | **GET** /writing-workspace---outline | Get project outline
[**getWritingWorkspaceProject**](WritingWorkspaceApi.md#getWritingWorkspaceProject) | **GET** /writing-workspace---project | Load writing project for workspace
[**saveProjectOutline**](WritingWorkspaceApi.md#saveProjectOutline) | **POST** /writing-workspace---outline | Save project outline
[**updateOutlineItem**](WritingWorkspaceApi.md#updateOutlineItem) | **PUT** /writing-workspace---outline | Update single outline item
[**updateWritingWorkspaceContent**](WritingWorkspaceApi.md#updateWritingWorkspaceContent) | **PUT** /writing-workspace---content | Update writing project content
[**writingWorkspaceHistoryGet**](WritingWorkspaceApi.md#writingWorkspaceHistoryGet) | **GET** /writing-workspace---history | Get version history for a project
[**writingWorkspaceHistoryPost**](WritingWorkspaceApi.md#writingWorkspaceHistoryPost) | **POST** /writing-workspace---history | Create a manual version
[**writingWorkspaceHistoryPut**](WritingWorkspaceApi.md#writingWorkspaceHistoryPut) | **PUT** /writing-workspace---history | Restore a version



## autoSaveWritingWorkspaceProject

> AutoSaveWritingWorkspaceProject200Response autoSaveWritingWorkspaceProject(autoSaveWritingWorkspaceProjectRequest)

Auto-save writing project content

Performs background auto-save of project content with conflict detection and rate limiting

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.WritingWorkspaceApi();
let autoSaveWritingWorkspaceProjectRequest = new PyriWebSystemApi.AutoSaveWritingWorkspaceProjectRequest(); // AutoSaveWritingWorkspaceProjectRequest | Auto-save request data. For new projects, omit project_id to create a new project.
apiInstance.autoSaveWritingWorkspaceProject(autoSaveWritingWorkspaceProjectRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **autoSaveWritingWorkspaceProjectRequest** | [**AutoSaveWritingWorkspaceProjectRequest**](AutoSaveWritingWorkspaceProjectRequest.md)| Auto-save request data. For new projects, omit project_id to create a new project. | 

### Return type

[**AutoSaveWritingWorkspaceProject200Response**](AutoSaveWritingWorkspaceProject200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json


## deleteOutlineItem

> DeleteOutlineItem200Response deleteOutlineItem(projectId, itemId)

Delete outline item

Soft deletes an outline item from a project

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.WritingWorkspaceApi();
let projectId = 56; // Number | ID of the project
let itemId = "itemId_example"; // String | ID of the outline item to delete
apiInstance.deleteOutlineItem(projectId, itemId).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **projectId** | **Number**| ID of the project | 
 **itemId** | **String**| ID of the outline item to delete | 

### Return type

[**DeleteOutlineItem200Response**](DeleteOutlineItem200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## deleteWritingWorkspaceProject

> DeleteWritingWorkspaceProject200Response deleteWritingWorkspaceProject(projectId, opts)

Delete writing project

Permanently delete a writing project with all its associated data. Creates a backup before deletion.

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.WritingWorkspaceApi();
let projectId = 1; // Number | ID of the project to delete
let opts = {
  'deleteWritingWorkspaceProjectRequest': new PyriWebSystemApi.DeleteWritingWorkspaceProjectRequest() // DeleteWritingWorkspaceProjectRequest | Optional delete request data (can also use query parameter)
};
apiInstance.deleteWritingWorkspaceProject(projectId, opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **projectId** | **Number**| ID of the project to delete | 
 **deleteWritingWorkspaceProjectRequest** | [**DeleteWritingWorkspaceProjectRequest**](DeleteWritingWorkspaceProjectRequest.md)| Optional delete request data (can also use query parameter) | [optional] 

### Return type

[**DeleteWritingWorkspaceProject200Response**](DeleteWritingWorkspaceProject200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json


## getProjectOutline

> OutlineCollection getProjectOutline(projectId)

Get project outline

Retrieves the complete outline for a writing project

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.WritingWorkspaceApi();
let projectId = 56; // Number | ID of the project to get outline for
apiInstance.getProjectOutline(projectId).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **projectId** | **Number**| ID of the project to get outline for | 

### Return type

[**OutlineCollection**](OutlineCollection.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## getWritingWorkspaceProject

> GetWritingWorkspaceProject200Response getWritingWorkspaceProject(projectId)

Load writing project for workspace

Loads a complete writing project with all sections, annotations, and metadata for the writing workspace

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.WritingWorkspaceApi();
let projectId = 56; // Number | ID of the project to load
apiInstance.getWritingWorkspaceProject(projectId).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **projectId** | **Number**| ID of the project to load | 

### Return type

[**GetWritingWorkspaceProject200Response**](GetWritingWorkspaceProject200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## saveProjectOutline

> SaveProjectOutline200Response saveProjectOutline(outlineRequest)

Save project outline

Saves a complete outline for a writing project

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.WritingWorkspaceApi();
let outlineRequest = new PyriWebSystemApi.OutlineRequest(); // OutlineRequest | 
apiInstance.saveProjectOutline(outlineRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **outlineRequest** | [**OutlineRequest**](OutlineRequest.md)|  | 

### Return type

[**SaveProjectOutline200Response**](SaveProjectOutline200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json


## updateOutlineItem

> UpdateOutlineItem200Response updateOutlineItem(outlineItemUpdateRequest)

Update single outline item

Updates a single outline item in a project

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.WritingWorkspaceApi();
let outlineItemUpdateRequest = new PyriWebSystemApi.OutlineItemUpdateRequest(); // OutlineItemUpdateRequest | 
apiInstance.updateOutlineItem(outlineItemUpdateRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **outlineItemUpdateRequest** | [**OutlineItemUpdateRequest**](OutlineItemUpdateRequest.md)|  | 

### Return type

[**UpdateOutlineItem200Response**](UpdateOutlineItem200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json


## updateWritingWorkspaceContent

> UpdateWritingWorkspaceContent200Response updateWritingWorkspaceContent(updateWritingWorkspaceContentRequest)

Update writing project content

Performs full content update with version control, outline generation, and citation extraction

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.WritingWorkspaceApi();
let updateWritingWorkspaceContentRequest = new PyriWebSystemApi.UpdateWritingWorkspaceContentRequest(); // UpdateWritingWorkspaceContentRequest | Content update request data
apiInstance.updateWritingWorkspaceContent(updateWritingWorkspaceContentRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **updateWritingWorkspaceContentRequest** | [**UpdateWritingWorkspaceContentRequest**](UpdateWritingWorkspaceContentRequest.md)| Content update request data | 

### Return type

[**UpdateWritingWorkspaceContent200Response**](UpdateWritingWorkspaceContent200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json


## writingWorkspaceHistoryGet

> WritingWorkspaceHistoryGet200Response writingWorkspaceHistoryGet(projectId, opts)

Get version history for a project

List all versions for a project or get a specific version

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.WritingWorkspaceApi();
let projectId = 56; // Number | ID of the project to get version history for
let opts = {
  'versionId': 56, // Number | ID of specific version to retrieve (if not provided, lists all versions)
  'limit': 20, // Number | Maximum number of versions to return (1-50, default 20)
  'offset': 0 // Number | Number of versions to skip for pagination (default 0)
};
apiInstance.writingWorkspaceHistoryGet(projectId, opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **projectId** | **Number**| ID of the project to get version history for | 
 **versionId** | **Number**| ID of specific version to retrieve (if not provided, lists all versions) | [optional] 
 **limit** | **Number**| Maximum number of versions to return (1-50, default 20) | [optional] [default to 20]
 **offset** | **Number**| Number of versions to skip for pagination (default 0) | [optional] [default to 0]

### Return type

[**WritingWorkspaceHistoryGet200Response**](WritingWorkspaceHistoryGet200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## writingWorkspaceHistoryPost

> WritingWorkspaceHistoryPost200Response writingWorkspaceHistoryPost(createWritingProjectVersionRequest)

Create a manual version

Create a manual version snapshot of the current project state

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.WritingWorkspaceApi();
let createWritingProjectVersionRequest = new PyriWebSystemApi.CreateWritingProjectVersionRequest(); // CreateWritingProjectVersionRequest | 
apiInstance.writingWorkspaceHistoryPost(createWritingProjectVersionRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **createWritingProjectVersionRequest** | [**CreateWritingProjectVersionRequest**](CreateWritingProjectVersionRequest.md)|  | 

### Return type

[**WritingWorkspaceHistoryPost200Response**](WritingWorkspaceHistoryPost200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json


## writingWorkspaceHistoryPut

> WritingWorkspaceHistoryPut200Response writingWorkspaceHistoryPut(restoreWritingProjectVersionRequest)

Restore a version

Restore the project to a specific version state

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.WritingWorkspaceApi();
let restoreWritingProjectVersionRequest = new PyriWebSystemApi.RestoreWritingProjectVersionRequest(); // RestoreWritingProjectVersionRequest | 
apiInstance.writingWorkspaceHistoryPut(restoreWritingProjectVersionRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **restoreWritingProjectVersionRequest** | [**RestoreWritingProjectVersionRequest**](RestoreWritingProjectVersionRequest.md)|  | 

### Return type

[**WritingWorkspaceHistoryPut200Response**](WritingWorkspaceHistoryPut200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json

