# # PublicationDetail

## Properties

Name | Type | Description | Notes
------------ | ------------- | ------------- | -------------
**account_id** | **int** | Account ID | [optional]
**content** | **string** | Publication text | [optional]
**comment** | **string** | First comment on the publication | [optional]
**link** | **string** | External link for the publication | [optional]
**title** | **string** | Publication title | [optional]
**tiktok_comment** | **bool** | Allow comments on TikTok | [optional]
**tiktok_duet** | **bool** | Allow duets on TikTok | [optional]
**tiktok_stitch** | **bool** | Allow stitch on TikTok | [optional]
**tiktok_privacy_status** | [**\Postmypost\RestSdk\Model\PublicationDetailTikTokPrivacyStatusEnum**](PublicationDetailTikTokPrivacyStatusEnum.md) |  | [optional]
**youtube_privacy_status** | [**\Postmypost\RestSdk\Model\PublicationDetailYouTubePrivacyStatusEnum**](PublicationDetailYouTubePrivacyStatusEnum.md) |  | [optional]
**x_reply_settings** | [**\Postmypost\RestSdk\Model\PublicationDetailXReplySettingsEnum**](PublicationDetailXReplySettingsEnum.md) |  | [optional]
**instagram_share_to_feed** | **bool** | Share to Instagram feed | [optional]
**nsfw** | **bool** | Not safe for work flag | [optional]
**is_ai_generated** | **bool** | Mark the post as AI-generated on supported platforms. | [optional]
**files** | [**\Postmypost\RestSdk\Model\PublicationFileResponseEnum[]**](PublicationFileResponseEnum.md) | List of files attached to the publication | [optional]
**publication_type** | [**\Postmypost\RestSdk\Model\PublicationDetailPublicationTypeEnum**](PublicationDetailPublicationTypeEnum.md) |  |

[[Back to Model list]](../../README.md#models) [[Back to API list]](../../README.md#endpoints) [[Back to README]](../../README.md)
