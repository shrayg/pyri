# PyriWebSystemApi.WritingProjectVersion

## Properties

Name | Type | Description | Notes
------------ | ------------- | ------------- | -------------
**id** | **Number** | Version ID | [optional] 
**projectId** | **Number** | Project ID | [optional] 
**userId** | **Number** | User ID | [optional] 
**versionNumber** | **Number** | Sequential version number | [optional] 
**title** | **String** | Version title (project title at time of version) | [optional] 
**content** | **String** | HTML content (only included for specific version requests) | [optional] 
**contentPlain** | **String** | Plain text content (only included for specific version requests) | [optional] 
**wordCount** | **Number** | Word count at time of version | [optional] 
**characterCount** | **Number** | Character count at time of version | [optional] 
**versionType** | **String** | Type of version | [optional] 
**triggerReason** | **String** | What triggered the version creation | [optional] 
**versionComment** | **String** | User or system comment about the version | [optional] 
**metadata** | [**WritingProjectVersionMetadata**](WritingProjectVersionMetadata.md) |  | [optional] 
**createdAt** | **Date** | Version creation timestamp | [optional] 
**updatedAt** | **Date** | Last update timestamp | [optional] 



## Enum: VersionTypeEnum


* `auto` (value: `"auto"`)

* `manual` (value: `"manual"`)

* `milestone` (value: `"milestone"`)

* `daily` (value: `"daily"`)

* `pre_operation` (value: `"pre_operation"`)




