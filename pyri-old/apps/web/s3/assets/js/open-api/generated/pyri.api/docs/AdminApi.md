# PyriWebSystemApi.AdminApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**b1379f6489eb2cedd749f0d7b88e10c0**](AdminApi.md#b1379f6489eb2cedd749f0d7b88e10c0) | **GET** /admin-usage-analytics--- | Get Usage Analytics
[**f8701230609674c93ecab42bc6e5fe13**](AdminApi.md#f8701230609674c93ecab42bc6e5fe13) | **GET** /admin-ai-performance-metrics--- | Get AI Performance Metrics



## b1379f6489eb2cedd749f0d7b88e10c0

> B1379f6489eb2cedd749f0d7b88e10c0200Response b1379f6489eb2cedd749f0d7b88e10c0(opts)

Get Usage Analytics

Retrieve platform usage analytics for administrative monitoring

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.AdminApi();
let opts = {
  'period': "'daily'", // String | Analytics period
  'startDate': new Date("2013-10-20"), // Date | Start date for analytics
  'endDate': new Date("2013-10-20") // Date | End date for analytics
};
apiInstance.b1379f6489eb2cedd749f0d7b88e10c0(opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **period** | **String**| Analytics period | [optional] [default to &#39;daily&#39;]
 **startDate** | **Date**| Start date for analytics | [optional] 
 **endDate** | **Date**| End date for analytics | [optional] 

### Return type

[**B1379f6489eb2cedd749f0d7b88e10c0200Response**](B1379f6489eb2cedd749f0d7b88e10c0200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## f8701230609674c93ecab42bc6e5fe13

> F8701230609674c93ecab42bc6e5fe13200Response f8701230609674c93ecab42bc6e5fe13(opts)

Get AI Performance Metrics

Retrieve AI model performance metrics for administrative monitoring

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.AdminApi();
let opts = {
  'period': "'daily'", // String | Time period for metrics
  'startDate': new Date("2013-10-20"), // Date | Start date for metrics range
  'endDate': new Date("2013-10-20") // Date | End date for metrics range
};
apiInstance.f8701230609674c93ecab42bc6e5fe13(opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **period** | **String**| Time period for metrics | [optional] [default to &#39;daily&#39;]
 **startDate** | **Date**| Start date for metrics range | [optional] 
 **endDate** | **Date**| End date for metrics range | [optional] 

### Return type

[**F8701230609674c93ecab42bc6e5fe13200Response**](F8701230609674c93ecab42bc6e5fe13200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json

