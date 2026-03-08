# PyriWebSystemApi.KnowledgeGraphApi

All URIs are relative to */api*

Method | HTTP request | Description
------------- | ------------- | -------------
[**knowledgeGraphChunksPost**](KnowledgeGraphApi.md#knowledgeGraphChunksPost) | **POST** /knowledge-graph---chunks | Retrieve chunk text content for knowledge graph nodes
[**knowledgeGraphHighlightsPost**](KnowledgeGraphApi.md#knowledgeGraphHighlightsPost) | **POST** /knowledge-graph---highlights | Retrieve highlight details for knowledge graph nodes
[**knowledgeGraphNodeSourceGet**](KnowledgeGraphApi.md#knowledgeGraphNodeSourceGet) | **GET** /knowledge-graph---node-source | Get detailed source information for a graph node (GET method)
[**knowledgeGraphNodeSourcePost**](KnowledgeGraphApi.md#knowledgeGraphNodeSourcePost) | **POST** /knowledge-graph---node-source | Get detailed source information for a graph node
[**knowledgeGraphQueryGet**](KnowledgeGraphApi.md#knowledgeGraphQueryGet) | **GET** /knowledge-graph---query | Get user&#39;s knowledge graph data
[**knowledgeGraphResetDelete**](KnowledgeGraphApi.md#knowledgeGraphResetDelete) | **DELETE** /knowledge-graph---reset | Reset user&#39;s Personal Knowledge Graph



## knowledgeGraphChunksPost

> KnowledgeGraphChunksPost200Response knowledgeGraphChunksPost(knowledgeGraphChunksPostRequest)

Retrieve chunk text content for knowledge graph nodes

Fetches chunk text content from chat microservice and enriches it with book metadata including title, author, cover image, and chapter information

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.KnowledgeGraphApi();
let knowledgeGraphChunksPostRequest = new PyriWebSystemApi.KnowledgeGraphChunksPostRequest(); // KnowledgeGraphChunksPostRequest | 
apiInstance.knowledgeGraphChunksPost(knowledgeGraphChunksPostRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **knowledgeGraphChunksPostRequest** | [**KnowledgeGraphChunksPostRequest**](KnowledgeGraphChunksPostRequest.md)|  | 

### Return type

[**KnowledgeGraphChunksPost200Response**](KnowledgeGraphChunksPost200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json


## knowledgeGraphHighlightsPost

> KnowledgeGraphHighlightsPost200Response knowledgeGraphHighlightsPost(knowledgeGraphHighlightsPostRequest)

Retrieve highlight details for knowledge graph nodes

Fetches highlight details including selected text, notes, and book metadata for specified highlight IDs

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.KnowledgeGraphApi();
let knowledgeGraphHighlightsPostRequest = new PyriWebSystemApi.KnowledgeGraphHighlightsPostRequest(); // KnowledgeGraphHighlightsPostRequest | 
apiInstance.knowledgeGraphHighlightsPost(knowledgeGraphHighlightsPostRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **knowledgeGraphHighlightsPostRequest** | [**KnowledgeGraphHighlightsPostRequest**](KnowledgeGraphHighlightsPostRequest.md)|  | 

### Return type

[**KnowledgeGraphHighlightsPost200Response**](KnowledgeGraphHighlightsPost200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json


## knowledgeGraphNodeSourceGet

> KnowledgeGraphNodeSourceGet200Response knowledgeGraphNodeSourceGet(nodeId, nodeType)

Get detailed source information for a graph node (GET method)

Retrieves detailed information for a node via GET request

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.KnowledgeGraphApi();
let nodeId = "highlight_123"; // String | Unique identifier of the node
let nodeType = "nodeType_example"; // String | Type of node
apiInstance.knowledgeGraphNodeSourceGet(nodeId, nodeType).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **nodeId** | **String**| Unique identifier of the node | 
 **nodeType** | **String**| Type of node | 

### Return type

[**KnowledgeGraphNodeSourceGet200Response**](KnowledgeGraphNodeSourceGet200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## knowledgeGraphNodeSourcePost

> KnowledgeGraphNodeSourcePost200Response knowledgeGraphNodeSourcePost(knowledgeGraphNodeSourcePostRequest)

Get detailed source information for a graph node

Retrieves detailed information including full text, context, and related data for a specific node in the knowledge graph

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.KnowledgeGraphApi();
let knowledgeGraphNodeSourcePostRequest = new PyriWebSystemApi.KnowledgeGraphNodeSourcePostRequest(); // KnowledgeGraphNodeSourcePostRequest | 
apiInstance.knowledgeGraphNodeSourcePost(knowledgeGraphNodeSourcePostRequest).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **knowledgeGraphNodeSourcePostRequest** | [**KnowledgeGraphNodeSourcePostRequest**](KnowledgeGraphNodeSourcePostRequest.md)|  | 

### Return type

[**KnowledgeGraphNodeSourcePost200Response**](KnowledgeGraphNodeSourcePost200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: application/json
- **Accept**: application/json


## knowledgeGraphQueryGet

> KnowledgeGraphQueryGet200Response knowledgeGraphQueryGet(action, opts)

Get user&#39;s knowledge graph data

Retrieves the user&#39;s personal knowledge graph including topics, insights, sources, and relationships from the persona service. Supports cursor-based pagination for streaming large graphs.

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.KnowledgeGraphApi();
let action = "action_example"; // String | Action to perform
let opts = {
  'limit': 200, // Number | Maximum number of nodes to return per request (for pagination)
  'cursor': "cursor_example", // String | Pagination cursor from previous response (for subsequent requests)
  'bookId': 56, // Number | Filter nodes by book ID
  'highlightId': 56, // Number | Filter nodes by highlight ID
  'writingId': 56, // Number | Filter nodes by writing project ID
  'dateFrom': new Date("Wed Jan 01 00:00:00 UTC 2025"), // Date | Filter nodes created from this date (ISO 8601 format: YYYY-MM-DD)
  'dateTo': new Date("Wed Dec 31 00:00:00 UTC 2025") // Date | Filter nodes created until this date (ISO 8601 format: YYYY-MM-DD)
};
apiInstance.knowledgeGraphQueryGet(action, opts).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **action** | **String**| Action to perform | 
 **limit** | **Number**| Maximum number of nodes to return per request (for pagination) | [optional] 
 **cursor** | **String**| Pagination cursor from previous response (for subsequent requests) | [optional] 
 **bookId** | **Number**| Filter nodes by book ID | [optional] 
 **highlightId** | **Number**| Filter nodes by highlight ID | [optional] 
 **writingId** | **Number**| Filter nodes by writing project ID | [optional] 
 **dateFrom** | **Date**| Filter nodes created from this date (ISO 8601 format: YYYY-MM-DD) | [optional] 
 **dateTo** | **Date**| Filter nodes created until this date (ISO 8601 format: YYYY-MM-DD) | [optional] 

### Return type

[**KnowledgeGraphQueryGet200Response**](KnowledgeGraphQueryGet200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json


## knowledgeGraphResetDelete

> KnowledgeGraphResetDelete200Response knowledgeGraphResetDelete(action)

Reset user&#39;s Personal Knowledge Graph

**WARNING: DESTRUCTIVE OPERATION** - Permanently deletes all Personal Knowledge Graph data for the authenticated user, including all nodes, relationships, evidence, topics, and insights. This action cannot be undone. Calls DELETE /api/v1/users/{user_id} on the Persona microservice to remove all Neo4j graph data.

### Example

```javascript
import PyriWebSystemApi from 'pyri_web_system_api';
let defaultClient = PyriWebSystemApi.ApiClient.instance;
// Configure Bearer (JWT) access token for authorization: bearerAuth
let bearerAuth = defaultClient.authentications['bearerAuth'];
bearerAuth.accessToken = "YOUR ACCESS TOKEN"

let apiInstance = new PyriWebSystemApi.KnowledgeGraphApi();
let action = "action_example"; // String | Action to perform (must be 'reset_pkg')
apiInstance.knowledgeGraphResetDelete(action).then((data) => {
  console.log('API called successfully. Returned data: ' + data);
}, (error) => {
  console.error(error);
});

```

### Parameters


Name | Type | Description  | Notes
------------- | ------------- | ------------- | -------------
 **action** | **String**| Action to perform (must be &#39;reset_pkg&#39;) | 

### Return type

[**KnowledgeGraphResetDelete200Response**](KnowledgeGraphResetDelete200Response.md)

### Authorization

[bearerAuth](../README.md#bearerAuth)

### HTTP request headers

- **Content-Type**: Not defined
- **Accept**: application/json

