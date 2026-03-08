# PyriWebSystemApi.SettingsApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**getAICompanionSettings**](SettingsApi.md#getAICompanionSettings) | **GET** /settings-ai-companion--- | Get AI companion settings
[**saveAICompanionSettings**](SettingsApi.md#saveAICompanionSettings) | **POST** /settings-ai-companion--- | Save AI companion settings



## getAICompanionSettings

> GetAICompanionSettings200Response getAICompanionSettings()

Get AI companion settings

Returns user&#39;s AI companion settings including interaction style, proactivity level, and knowledge areas with reference data

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.SettingsApi();
apiInstance.getAICompanionSettings().then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters

This endpoint does not need any parameter.

### Return type

[**GetAICompanionSettings200Response**](GetAICompanionSettings200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## saveAICompanionSettings

> SaveAICompanionSettings200Response saveAICompanionSettings(saveAICompanionSettingsRequest)

Save AI companion settings

Updates user&#39;s AI companion settings including interaction style, proactivity level, and knowledge areas

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.SettingsApi();
let saveAICompanionSettingsRequest = new PyriWebSystemApi.SaveAICompanionSettingsRequest(); // SaveAICompanionSettingsRequest | 
apiInstance.saveAICompanionSettings(saveAICompanionSettingsRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **saveAICompanionSettingsRequest** | [**SaveAICompanionSettingsRequest**](SaveAICompanionSettingsRequest.md)|  | 

### Return type

[**SaveAICompanionSettings200Response**](SaveAICompanionSettings200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json

