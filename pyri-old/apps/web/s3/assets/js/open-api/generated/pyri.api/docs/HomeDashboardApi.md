# PyriWebSystemApi.HomeDashboardApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**getKnowledgeGraphData**](HomeDashboardApi.md#getKnowledgeGraphData) | **GET** /home-app-user---knowledge-graph | Get Knowledge Graph Data for Home Dashboard
[**getReadingProgress**](HomeDashboardApi.md#getReadingProgress) | **GET** /home-app-user---reading-progress | Get Reading Progress for Home Dashboard
[**getWritingProgress**](HomeDashboardApi.md#getWritingProgress) | **GET** /home-app-user---writing-progress | Get Writing Progress for Home Dashboard



## getKnowledgeGraphData

> GetKnowledgeGraphData200Response getKnowledgeGraphData()

Get Knowledge Graph Data for Home Dashboard

Retrieves knowledge graph data for books read by the authenticated user

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.HomeDashboardApi();
apiInstance.getKnowledgeGraphData().then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters

This endpoint does not need any parameter.

### Return type

[**GetKnowledgeGraphData200Response**](GetKnowledgeGraphData200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## getReadingProgress

> GetReadingProgress200Response getReadingProgress(opts)

Get Reading Progress for Home Dashboard

Retrieves books with reading progress for the authenticated user&#39;s home dashboard

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.HomeDashboardApi();
let opts = {
  'limit': 5 // Number | Maximum number of books to return (1-10, default: 5)
};
apiInstance.getReadingProgress(opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **limit** | **Number**| Maximum number of books to return (1-10, default: 5) | [optional] [default to 5]

### Return type

[**GetReadingProgress200Response**](GetReadingProgress200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## getWritingProgress

> GetWritingProgress200Response getWritingProgress()

Get Writing Progress for Home Dashboard

Retrieves writing projects and progress for the authenticated user&#39;s home dashboard

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.HomeDashboardApi();
apiInstance.getWritingProgress().then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters

This endpoint does not need any parameter.

### Return type

[**GetWritingProgress200Response**](GetWritingProgress200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json

