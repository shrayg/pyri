# PyriWebSystemApi.AdminSystemLogsApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**adminSystemLogsGet**](AdminSystemLogsApi.md#adminSystemLogsGet) | **GET** /admin-system-logs | Get system logs and monitoring data
[**adminSystemLogsPost**](AdminSystemLogsApi.md#adminSystemLogsPost) | **POST** /admin-system-logs | Execute system operations



## adminSystemLogsGet

> AdminSystemLogsGet200Response adminSystemLogsGet(opts)

Get system logs and monitoring data

Retrieve error logs, performance metrics, and job health status for admin monitoring

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';

let apiInstance = new PyriWebSystemApi.AdminSystemLogsApi();
let opts = {
  'action': "'dashboard'", // String | Action to perform
  'period': "'24h'", // String | Time period for log filtering
  'logType': "logType_example", // String | Type of log file to get context from (required when action=log_context)
  'lineNumber': 56 // Number | Line number to get context around (required when action=log_context)
};
apiInstance.adminSystemLogsGet(opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **action** | **String**| Action to perform | [optional] [default to &#39;dashboard&#39;]
 **period** | **String**| Time period for log filtering | [optional] [default to &#39;24h&#39;]
 **logType** | **String**| Type of log file to get context from (required when action&#x3D;log_context) | [optional] 
 **lineNumber** | **Number**| Line number to get context around (required when action&#x3D;log_context) | [optional] 

### Return type

[**AdminSystemLogsGet200Response**](AdminSystemLogsGet200Response.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## adminSystemLogsPost

> AdminSystemLogsPost200Response adminSystemLogsPost(adminSystemLogsPostRequest)

Execute system operations

Run console scripts or perform system administration tasks

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';

let apiInstance = new PyriWebSystemApi.AdminSystemLogsApi();
let adminSystemLogsPostRequest = new PyriWebSystemApi.AdminSystemLogsPostRequest(); // AdminSystemLogsPostRequest | 
apiInstance.adminSystemLogsPost(adminSystemLogsPostRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **adminSystemLogsPostRequest** | [**AdminSystemLogsPostRequest**](AdminSystemLogsPostRequest.md)|  | 

### Return type

[**AdminSystemLogsPost200Response**](AdminSystemLogsPost200Response.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json

