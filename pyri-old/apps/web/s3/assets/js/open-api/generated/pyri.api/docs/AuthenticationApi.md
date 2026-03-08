# PyriWebSystemApi.AuthenticationApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**getCognitoConfig**](AuthenticationApi.md#getCognitoConfig) | **GET** /cognito-config | Get Cognito authentication configuration
[**userLogin**](AuthenticationApi.md#userLogin) | **POST** /_user-login | User Login
[**userOnboardingStatusGet**](AuthenticationApi.md#userOnboardingStatusGet) | **GET** /user-onboarding-status | Get user onboarding status



## getCognitoConfig

> GetCognitoConfig200Response getCognitoConfig()

Get Cognito authentication configuration

Returns environment-specific Cognito configuration for frontend authentication setup

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';

let apiInstance = new PyriWebSystemApi.AuthenticationApi();
apiInstance.getCognitoConfig().then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters

This endpoint does not need any parameter.

### Return type

[**GetCognitoConfig200Response**](GetCognitoConfig200Response.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## userLogin

> UserLogin200Response userLogin(userLoginRequest)

User Login

Handles JWT token login and session creation. Called after successful OIDC authentication.

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';

let apiInstance = new PyriWebSystemApi.AuthenticationApi();
let userLoginRequest = new PyriWebSystemApi.UserLoginRequest(); // UserLoginRequest | 
apiInstance.userLogin(userLoginRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **userLoginRequest** | [**UserLoginRequest**](UserLoginRequest.md)|  | 

### Return type

[**UserLogin200Response**](UserLogin200Response.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json


## userOnboardingStatusGet

> UserOnboardingStatusGet200Response userOnboardingStatusGet()

Get user onboarding status

Determines if the authenticated user is new (needs onboarding) or returning (goes to app)

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.AuthenticationApi();
apiInstance.userOnboardingStatusGet().then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters

This endpoint does not need any parameter.

### Return type

[**UserOnboardingStatusGet200Response**](UserOnboardingStatusGet200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json

