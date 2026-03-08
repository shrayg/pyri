# PyriWebSystemApi.PyriBookDetailData

## Properties

Name | Type | Description | Notes
------------ | ------------- | ------------- | -------------
**book** | [**PyriBookDetailBook**](PyriBookDetailBook.md) |  | [optional] 
**progress** | [**PyriBookDetailProgress**](PyriBookDetailProgress.md) |  | [optional] 
**recentNotes** | [**[PyriBookDetailRecentNote]**](PyriBookDetailRecentNote.md) |  | [optional] 
**noteStats** | [**PyriBookDetailNoteStats**](PyriBookDetailNoteStats.md) |  | [optional] 
**summary** | [**PyriBookDetailSummary**](PyriBookDetailSummary.md) |  | [optional] 
**permanentNotes** | [**[PyriBookDetailPermanentNote]**](PyriBookDetailPermanentNote.md) |  | [optional] 
**permanentNotesPagination** | [**PyriBookDetailPaginationInfo**](PyriBookDetailPaginationInfo.md) |  | [optional] 
**insights** | [**PyriBookDetailInsights**](PyriBookDetailInsights.md) |  | [optional] 
**importId** | **Number** | Import job ID (only present when action&#x3D;get_import_status) | [optional] 
**status** | **String** | Import status (only present when action&#x3D;get_import_status) | [optional] 
**bookId** | **Number** | Book ID (only present when action&#x3D;get_import_status) | [optional] 
**bookTitle** | **String** | Book title (only present when action&#x3D;get_import_status) | [optional] 
**importedCount** | **Number** | Number of imported annotations (only present when action&#x3D;get_import_status) | [optional] 
**totalCount** | **Number** | Total annotations processed (only present when action&#x3D;get_import_status) | [optional] 
**unmatchedCount** | **Number** | Number of unmatched annotations (only present when action&#x3D;get_import_status) | [optional] 
**skippedDuplicates** | **Number** | Number of duplicate annotations skipped (only present when action&#x3D;get_import_status) | [optional] 
**errorMessage** | **String** | Error message if import failed (only present when action&#x3D;get_import_status) | [optional] 
**startedAt** | **Date** | Import start time (only present when action&#x3D;get_import_status) | [optional] 
**completedAt** | **Date** | Import completion time (only present when action&#x3D;get_import_status) | [optional] 
**createdAt** | **Date** | Import creation time (only present when action&#x3D;get_import_status) | [optional] 



## Enum: StatusEnum


* `pending` (value: `"pending"`)

* `processing` (value: `"processing"`)

* `completed` (value: `"completed"`)

* `failed` (value: `"failed"`)




