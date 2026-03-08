# PyriWebSystemApi.PyriBookDetailBook

## Properties

Name | Type | Description | Notes
------------ | ------------- | ------------- | -------------
**id** | **Number** |  | [optional] 
**title** | **String** |  | [optional] 
**author** | **String** |  | [optional] 
**isbn** | **String** |  | [optional] 
**format** | **String** |  | [optional] 
**category** | **String** |  | [optional] 
**coverImage** | **String** |  | [optional] 
**rating** | **Number** |  | [optional] 
**totalPages** | **Number** |  | [optional] 
**fileSize** | **String** |  | [optional] 
**fileSizeBytes** | **Number** |  | [optional] 
**description** | **String** |  | [optional] 
**bookType** | **String** |  | [optional] 
**genre** | **String** |  | [optional] 
**uploadDate** | **Date** |  | [optional] 
**updatedAt** | **Date** |  | [optional] 
**tableOfContents** | [**[PyriBookDetailBookTableOfContentsInner]**](PyriBookDetailBookTableOfContentsInner.md) |  | [optional] 



## Enum: FormatEnum


* `EPUB` (value: `"EPUB"`)

* `PDF` (value: `"PDF"`)

* `TXT` (value: `"TXT"`)

* `MOBI` (value: `"MOBI"`)

* `AZW3` (value: `"AZW3"`)





## Enum: CategoryEnum


* `book` (value: `"book"`)

* `article` (value: `"article"`)

* `pdf` (value: `"pdf"`)





## Enum: BookTypeEnum


* `user_uploaded` (value: `"user_uploaded"`)

* `purchased` (value: `"purchased"`)

* `public_domain` (value: `"public_domain"`)




