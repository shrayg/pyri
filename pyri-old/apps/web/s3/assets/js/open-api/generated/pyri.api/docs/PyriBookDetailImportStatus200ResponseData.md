# PyriWebSystemApi.PyriBookDetailImportStatus200ResponseData

## Properties

Name | Type | Description | Notes
------------ | ------------- | ------------- | -------------
**importId** | **Number** | Import job ID | [optional] 
**status** | **String** | Current status of the import job | [optional] 
**importedCount** | **Number** | Number of successfully imported annotations | [optional] 
**totalCount** | **Number** | Total number of annotations processed | [optional] 
**unmatchedCount** | **Number** | Number of annotations that could not be matched | [optional] 
**skippedDuplicates** | **Number** | Number of duplicate annotations skipped | [optional] 
**errorMessage** | **String** | Error message if import failed | [optional] 
**startedAt** | **Date** | When the import started processing | [optional] 
**completedAt** | **Date** | When the import completed | [optional] 
**createdAt** | **Date** | When the import job was created | [optional] 



## Enum: StatusEnum


* `pending` (value: `"pending"`)

* `processing` (value: `"processing"`)

* `completed` (value: `"completed"`)

* `failed` (value: `"failed"`)




