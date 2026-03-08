# PyriWebSystemApi.SystemLogEntry

## Properties

Name | Type | Description | Notes
------------ | ------------- | ------------- | -------------
**timestamp** | **Date** | When the log entry was created | [optional] 
**errorType** | **String** | Type of error or event | [optional] 
**affectedModule** | **String** | System module that generated the log | [optional] 
**severity** | **String** | Severity level of the log entry | [optional] 
**message** | **String** | Log message content | [optional] 
**lineNumber** | **Number** | Line number in the log file | [optional] 
**contextStart** | **Number** | Starting line for context view | [optional] 
**contextEnd** | **Number** | Ending line for context view | [optional] 



## Enum: SeverityEnum


* `critical` (value: `"critical"`)

* `warning` (value: `"warning"`)

* `info` (value: `"info"`)




