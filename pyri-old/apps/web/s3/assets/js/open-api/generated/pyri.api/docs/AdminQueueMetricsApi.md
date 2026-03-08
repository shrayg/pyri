# PyriWebSystemApi.AdminQueueMetricsApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**adminQueueMetricsGet**](AdminQueueMetricsApi.md#adminQueueMetricsGet) | **GET** /admin-queue-metrics--- | Admin Queue Metrics Dashboard API



## adminQueueMetricsGet

> AdminQueueMetricsGet200Response adminQueueMetricsGet(opts)

Admin Queue Metrics Dashboard API

Retrieves queue performance metrics, job statistics, circuit breaker status, and error distribution for admin monitoring

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.AdminQueueMetricsApi();
let opts = {
  'action': "'dashboard'", // String | Action to perform
  'period': "'24h'", // String | Time period for metrics (dashboard action)
  'jobType': "jobType_example", // String | Filter by job type (job_history action)
  'eventType': "eventType_example", // String | Filter by event type (job_history action)
  'limit': 100, // Number | Maximum number of records to return (job_history action)
  'serviceName': "'chat_microservice'" // String | Service name for circuit breaker status (circuit_status action)
};
apiInstance.adminQueueMetricsGet(opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **action** | **String**| Action to perform | [optional] [default to &#39;dashboard&#39;]
 **period** | **String**| Time period for metrics (dashboard action) | [optional] [default to &#39;24h&#39;]
 **jobType** | **String**| Filter by job type (job_history action) | [optional] 
 **eventType** | **String**| Filter by event type (job_history action) | [optional] 
 **limit** | **Number**| Maximum number of records to return (job_history action) | [optional] [default to 100]
 **serviceName** | **String**| Service name for circuit breaker status (circuit_status action) | [optional] [default to &#39;chat_microservice&#39;]

### Return type

[**AdminQueueMetricsGet200Response**](AdminQueueMetricsGet200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json

