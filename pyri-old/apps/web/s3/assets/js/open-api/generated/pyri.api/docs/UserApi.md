# PyriWebSystemApi.UserApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**getUserProfile**](UserApi.md#getUserProfile) | **GET** /_user-profile | Get User Profile
[**settingsUserProfilePreferencesGet**](UserApi.md#settingsUserProfilePreferencesGet) | **GET** /settings-user-profile-preferences--- | Get User Profile Preferences
[**settingsUserProfilePreferencesPost**](UserApi.md#settingsUserProfilePreferencesPost) | **POST** /settings-user-profile-preferences--- | Save User Profile Preferences
[**updateUserProfile**](UserApi.md#updateUserProfile) | **PUT** /_user-profile | Update User Profile
[**userAvatarGet**](UserApi.md#userAvatarGet) | **GET** /_user-avatar | Get User Avatar Image
[**userOnboardingStatusGet**](UserApi.md#userOnboardingStatusGet) | **GET** /user-onboarding-status | Get user onboarding status



## getUserProfile

> GetUserProfile200Response getUserProfile()

Get User Profile

Retrieve the current user&#39;s profile information including personal details, preferences, and statistics

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.UserApi();
apiInstance.getUserProfile().then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters

This endpoint does not need any parameter.

### Return type

[**GetUserProfile200Response**](GetUserProfile200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## settingsUserProfilePreferencesGet

> SettingsUserProfilePreferencesGet200Response settingsUserProfilePreferencesGet()

Get User Profile Preferences

Retrieve user&#39;s profile preferences including reading settings, notifications, and display options

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.UserApi();
apiInstance.settingsUserProfilePreferencesGet().then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters

This endpoint does not need any parameter.

### Return type

[**SettingsUserProfilePreferencesGet200Response**](SettingsUserProfilePreferencesGet200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## settingsUserProfilePreferencesPost

> Success settingsUserProfilePreferencesPost(settingsUserProfilePreferencesPostRequest)

Save User Profile Preferences

Save or update user&#39;s profile preferences including reading settings and display options

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.UserApi();
let settingsUserProfilePreferencesPostRequest = new PyriWebSystemApi.SettingsUserProfilePreferencesPostRequest(); // SettingsUserProfilePreferencesPostRequest | User preferences to save
apiInstance.settingsUserProfilePreferencesPost(settingsUserProfilePreferencesPostRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **settingsUserProfilePreferencesPostRequest** | [**SettingsUserProfilePreferencesPostRequest**](SettingsUserProfilePreferencesPostRequest.md)| User preferences to save | 

### Return type

[**Success**](Success.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json


## updateUserProfile

> Success updateUserProfile(updateUserProfileRequest)

Update User Profile

Update the current user&#39;s profile information

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.UserApi();
let updateUserProfileRequest = new PyriWebSystemApi.UpdateUserProfileRequest(); // UpdateUserProfileRequest | 
apiInstance.updateUserProfile(updateUserProfileRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **updateUserProfileRequest** | [**UpdateUserProfileRequest**](UpdateUserProfileRequest.md)|  | 

### Return type

[**Success**](Success.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json


## userAvatarGet

> File userAvatarGet(opts)

Get User Avatar Image

Retrieve user&#39;s avatar image file. Returns the actual image binary data.

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';

let apiInstance = new PyriWebSystemApi.UserApi();
let opts = {
  'userId': 1 // Number | User ID to get avatar for (defaults to current user)
};
apiInstance.userAvatarGet(opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **userId** | **Number**| User ID to get avatar for (defaults to current user) | [optional] [default to 1]

### Return type

**File**

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: image/*, text/plain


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

let apiInstance = new PyriWebSystemApi.UserApi();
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

