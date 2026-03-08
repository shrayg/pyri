# PyriWebSystemApi.AdminBugReportsApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**adminBugReportsDelete**](AdminBugReportsApi.md#adminBugReportsDelete) | **DELETE** /admin-bug-reports--- | Delete a bug report
[**adminBugReportsGet**](AdminBugReportsApi.md#adminBugReportsGet) | **GET** /admin-bug-reports--- | List bug reports
[**adminBugReportsPost**](AdminBugReportsApi.md#adminBugReportsPost) | **POST** /admin-bug-reports--- | Create a new bug report
[**adminBugReportsPut**](AdminBugReportsApi.md#adminBugReportsPut) | **PUT** /admin-bug-reports--- | Update a bug report



## adminBugReportsDelete

> AdminBugReportsPut200Response adminBugReportsDelete(action, adminBugReportsDeleteRequest)

Delete a bug report

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';

let apiInstance = new PyriWebSystemApi.AdminBugReportsApi();
let action = "action_example"; // String | Action to perform
let adminBugReportsDeleteRequest = new PyriWebSystemApi.AdminBugReportsDeleteRequest(); // AdminBugReportsDeleteRequest | 
apiInstance.adminBugReportsDelete(action, adminBugReportsDeleteRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **action** | **String**| Action to perform | 
 **adminBugReportsDeleteRequest** | [**AdminBugReportsDeleteRequest**](AdminBugReportsDeleteRequest.md)|  | 

### Return type

[**AdminBugReportsPut200Response**](AdminBugReportsPut200Response.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json


## adminBugReportsGet

> AdminBugReportsGet200Response adminBugReportsGet(action, opts)

List bug reports

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';

let apiInstance = new PyriWebSystemApi.AdminBugReportsApi();
let action = "action_example"; // String | Action to perform
let opts = {
  'page': 1, // Number | Page number
  'limit': 25, // Number | Items per page
  'search': "search_example", // String | Search term
  'status': "status_example", // String | Filter by bug status
  'sort': "'created_at'", // String | Sort column
  'dir': "'DESC'" // String | Sort direction
};
apiInstance.adminBugReportsGet(action, opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **action** | **String**| Action to perform | 
 **page** | **Number**| Page number | [optional] [default to 1]
 **limit** | **Number**| Items per page | [optional] [default to 25]
 **search** | **String**| Search term | [optional] 
 **status** | **String**| Filter by bug status | [optional] 
 **sort** | **String**| Sort column | [optional] [default to &#39;created_at&#39;]
 **dir** | **String**| Sort direction | [optional] [default to &#39;DESC&#39;]

### Return type

[**AdminBugReportsGet200Response**](AdminBugReportsGet200Response.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## adminBugReportsPost

> AdminBugReportsPost200Response adminBugReportsPost(action, bugReportCreate)

Create a new bug report

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';

let apiInstance = new PyriWebSystemApi.AdminBugReportsApi();
let action = "action_example"; // String | Action to perform
let bugReportCreate = new PyriWebSystemApi.BugReportCreate(); // BugReportCreate | 
apiInstance.adminBugReportsPost(action, bugReportCreate).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **action** | **String**| Action to perform | 
 **bugReportCreate** | [**BugReportCreate**](BugReportCreate.md)|  | 

### Return type

[**AdminBugReportsPost200Response**](AdminBugReportsPost200Response.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json


## adminBugReportsPut

> AdminBugReportsPut200Response adminBugReportsPut(action, bugReportUpdate)

Update a bug report

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';

let apiInstance = new PyriWebSystemApi.AdminBugReportsApi();
let action = "action_example"; // String | Action to perform
let bugReportUpdate = new PyriWebSystemApi.BugReportUpdate(); // BugReportUpdate | 
apiInstance.adminBugReportsPut(action, bugReportUpdate).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **action** | **String**| Action to perform | 
 **bugReportUpdate** | [**BugReportUpdate**](BugReportUpdate.md)|  | 

### Return type

[**AdminBugReportsPut200Response**](AdminBugReportsPut200Response.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json

