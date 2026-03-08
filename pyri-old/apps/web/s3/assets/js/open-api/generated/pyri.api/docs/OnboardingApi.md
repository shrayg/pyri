# PyriWebSystemApi.OnboardingApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**getOnboardingData**](OnboardingApi.md#getOnboardingData) | **GET** /onboarding--- | Get onboarding data
[**saveOnboardingData**](OnboardingApi.md#saveOnboardingData) | **POST** /onboarding--- | Complete onboarding



## getOnboardingData

> GetOnboardingData200Response getOnboardingData()

Get onboarding data

Retrieve default intellectual domains and user&#39;s current selections for onboarding form

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.OnboardingApi();
apiInstance.getOnboardingData().then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters

This endpoint does not need any parameter.

### Return type

[**GetOnboardingData200Response**](GetOnboardingData200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## saveOnboardingData

> SaveOnboardingData200Response saveOnboardingData(saveOnboardingDataRequest)

Complete onboarding

Save user&#39;s selected intellectual domains and complete onboarding process

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.OnboardingApi();
let saveOnboardingDataRequest = new PyriWebSystemApi.SaveOnboardingDataRequest(); // SaveOnboardingDataRequest | 
apiInstance.saveOnboardingData(saveOnboardingDataRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **saveOnboardingDataRequest** | [**SaveOnboardingDataRequest**](SaveOnboardingDataRequest.md)|  | 

### Return type

[**SaveOnboardingData200Response**](SaveOnboardingData200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json

