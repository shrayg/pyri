# PyriWebSystemApi.WritingApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**call2dde693353a91a578387489878d06b1a**](WritingApi.md#call2dde693353a91a578387489878d06b1a) | **GET** /_writing-categories | Get Writing Categories
[**call9bc4a1d9c3f1acfecd7943f640211e60**](WritingApi.md#call9bc4a1d9c3f1acfecd7943f640211e60) | **POST** /_writing-categories | Create Writing Category



## call2dde693353a91a578387489878d06b1a

> Model2dde693353a91a578387489878d06b1a200Response call2dde693353a91a578387489878d06b1a()

Get Writing Categories

Retrieve all available writing categories for organizing writing projects

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';

let apiInstance = new PyriWebSystemApi.WritingApi();
apiInstance.call2dde693353a91a578387489878d06b1a().then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters

This endpoint does not need any parameter.

### Return type

[**Model2dde693353a91a578387489878d06b1a200Response**](Model2dde693353a91a578387489878d06b1a200Response.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## call9bc4a1d9c3f1acfecd7943f640211e60

> Model9bc4a1d9c3f1acfecd7943f640211e60201Response call9bc4a1d9c3f1acfecd7943f640211e60(model9bc4a1d9c3f1acfecd7943f640211e60Request)

Create Writing Category

Create a new writing category

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';

let apiInstance = new PyriWebSystemApi.WritingApi();
let model9bc4a1d9c3f1acfecd7943f640211e60Request = new PyriWebSystemApi.Model9bc4a1d9c3f1acfecd7943f640211e60Request(); // Model9bc4a1d9c3f1acfecd7943f640211e60Request | 
apiInstance.call9bc4a1d9c3f1acfecd7943f640211e60(model9bc4a1d9c3f1acfecd7943f640211e60Request).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **model9bc4a1d9c3f1acfecd7943f640211e60Request** | [**Model9bc4a1d9c3f1acfecd7943f640211e60Request**](Model9bc4a1d9c3f1acfecd7943f640211e60Request.md)|  | 

### Return type

[**Model9bc4a1d9c3f1acfecd7943f640211e60201Response**](Model9bc4a1d9c3f1acfecd7943f640211e60201Response.md)

### Authorization

No authorization required

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json

