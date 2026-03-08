# PyriWebSystemApi.JobHealthStatus

## Properties

Name | Type | Description | Notes
------------ | ------------- | ------------- | -------------
**id** | **Number** | Job ID | [optional] 
**scriptName** | **String** | Name of the script | [optional] 
**scriptPath** | **String** | Full path to the script | [optional] 
**description** | **String** | Job description | [optional] 
**lastRunAt** | **Date** | When the job was last executed | [optional] 
**status** | **String** | Current job status | [optional] 
**errorMessage** | **String** | Error message if job failed | [optional] 
**executionTime** | **Number** | Execution time in seconds | [optional] 
**output** | **String** | Job output | [optional] 
**createdAt** | **Date** | When the job was created | [optional] 
**updatedAt** | **Date** | When the job was last updated | [optional] 



## Enum: StatusEnum


* `success` (value: `"success"`)

* `failed` (value: `"failed"`)

* `partial` (value: `"partial"`)

* `running` (value: `"running"`)




