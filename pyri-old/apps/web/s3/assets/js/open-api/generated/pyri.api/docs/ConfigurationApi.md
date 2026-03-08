# PyriWebSystemApi.ConfigurationApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**getSocketConfig**](ConfigurationApi.md#getSocketConfig) | **GET** /socket-config | Get Socket.IO configuration



## getSocketConfig

> GetSocketConfig200Response getSocketConfig()

Get Socket.IO configuration

Returns Socket.IO connection configuration for frontend clients including server URL and connection options

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';

let apiInstance = new PyriWebSystemApi.ConfigurationApi();
apiInstance.getSocketConfig().then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters

This endpoint does not need any parameter.

### Return type

[**GetSocketConfig200Response**](GetSocketConfig200Response.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json

