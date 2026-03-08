# PyriWebSystemApi.GetWritingWorkspaceProject200ResponseData

## Properties

Name | Type | Description | Notes
------------ | ------------- | ------------- | -------------
**id** | **Number** | Project ID | [optional] 
**title** | **String** | Project title | [optional] 
**description** | **String** | Project description | [optional] 
**category** | **String** |  | [optional] 
**status** | **String** |  | [optional] 
**wordCount** | **Number** | Current word count | [optional] 
**content** | **String** | HTML content | [optional] 
**contentPlain** | **String** | Plain text content | [optional] 
**contentStats** | [**GetWritingWorkspaceProject200ResponseDataContentStats**](GetWritingWorkspaceProject200ResponseDataContentStats.md) |  | [optional] 
**sections** | [**[GetWritingWorkspaceProject200ResponseDataSectionsInner]**](GetWritingWorkspaceProject200ResponseDataSectionsInner.md) |  | [optional] 
**annotations** | [**[GetWritingWorkspaceProject200ResponseDataAnnotationsInner]**](GetWritingWorkspaceProject200ResponseDataAnnotationsInner.md) |  | [optional] 
**editorConfig** | [**GetWritingWorkspaceProject200ResponseDataEditorConfig**](GetWritingWorkspaceProject200ResponseDataEditorConfig.md) |  | [optional] 
**createdAt** | **Date** |  | [optional] 
**updatedAt** | **Date** |  | [optional] 
**lastModified** | **Date** |  | [optional] 



## Enum: CategoryEnum


* `article` (value: `"article"`)

* `essay` (value: `"essay"`)

* `research` (value: `"research"`)

* `creative` (value: `"creative"`)

* `analysis` (value: `"analysis"`)

* `report` (value: `"report"`)

* `other` (value: `"other"`)





## Enum: StatusEnum


* `draft` (value: `"draft"`)

* `active` (value: `"active"`)

* `completed` (value: `"completed"`)

* `archived` (value: `"archived"`)




