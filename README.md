# Postmypost PHP REST SDK

Official PHP SDK for the Postmypost social media management (SMM) platform.

Postmypost is a secure, reliable platform for automating social media marketing, content scheduling, publishing,
analytics, and workflow management.
All integrations use only official APIs, so your accounts are safe from blocks and bans.

**Supported platforms:**
Instagram, Facebook, Twitter, Threads, Bluesky, LinkedIn, Pinterest, YouTube, Rutube, TikTok, Discord, Reddit,
VKontakte, Telegram, Viber, Odnoklassniki, Bitrix, Medium, Tumblr, Mastodon, Webhook.

## Getting Your API Token

To use the Postmypost API, you need an **access token** (API key), which is used as a Bearer token for authorization.

1. Sign up or log in to your [Postmypost account](https://api.postmypost.io/).
2. Go to the **Access Tokens** section in your account settings.
3. Create or copy your personal access token.
4. Use this token in your code examples as shown below.

**Never share your access token publicly or commit it to public repositories.**

## Installation

Install the SDK via Composer.

```bash
 composer require postmypost/php-rest-sdk
```

## API v5 local preview

Use `StudioMediaApi` and `studioMediaCreate` with `project_id`,
`source_file_id` and `cover_file_id` to save a separate version of a video
with its cover. Attach the returned `file_id` to a publication.

The preview includes `StudioContentApi`. On the named-operation server use
`studioContentCreate` for a new draft and `studioContentUpdate` for a change.
Supply `post_at` with a time zone offset when creating a draft. Omit it
when updating other fields to keep the date. A draft date alone does
not schedule delivery.
Send the entire `variants` array when replacing content. Omit it to retain
existing variants. [Request examples](test/Api/V5StudioTest.php) cover a removed video
cover and explicit `false` for `instagram.share_to_feed` and `ai_generated`.

Run `composer install` in this checkout and run the example from its root.

Preview.40 groups v5 operations into 19 API classes. Each class matches a
Swagger section. Update earlier v5 imports and use the matching local server.
For example, time zones now belong to `ReferenceApi`, and publication history
uses `GET /publications/{id}/history` with the publication ID in the path.
Use named arguments for optional parameters. The v4.1 API keeps its original signatures.

The existing client uses v4.1. The separate v5 client is generated from
`rest-v5.yaml` with OpenAPI Generator 7.28.0. Start the local Go API and
set `API_TOKEN` to its test token. Override the server URL as shown below.
This example chooses a time zone, creates a project, updates its settings
and sends an invitation. The local preview captures the email in Mailpit.

```php
<?php
require 'vendor/autoload.php';

use Postmypost\RestSdk\V5\Api\ProjectsApi;
use Postmypost\RestSdk\V5\Api\ReferenceApi;
use Postmypost\RestSdk\V5\Configuration;
use Postmypost\RestSdk\V5\Model\CreateProjectInvitationRequest;
use Postmypost\RestSdk\V5\Model\CreateProjectRequest;
use Postmypost\RestSdk\V5\Model\ProjectRuleName;
use Postmypost\RestSdk\V5\Model\ProjectSettingsPatch;
use Postmypost\RestSdk\V5\Model\UpdateProjectRequest;

$config = (new Configuration())
    ->setHost('http://127.0.0.1:18090/v5')
    ->setAccessToken(getenv('API_TOKEN'));
$projects = new ProjectsApi(null, $config);
$zones = (new ReferenceApi(null, $config))->getTimezones(id: 528)->getData();
if (!$zones) {
    throw new RuntimeException('Time zone unavailable');
}
$createKey = bin2hex(random_bytes(16));
[$created, , $headers] = $projects->createProjectWithHttpInfo(
    create_project_request: new CreateProjectRequest(['name' => 'Preview', 'timezone_id' => $zones[0]->getId()]),
    idempotency_key: $createKey,
);
$id = $created->getId();
$projects->updateProject(
    id: $id,
    if_match: array_change_key_case($headers)['etag'][0],
    update_project_request: new UpdateProjectRequest([
        'settings' => new ProjectSettingsPatch([
            'publication_time' => '12:30:00', 'hashtag_min' => 0, 'hashtag_max' => 3,
        ]),
    ]),
);
$choices = $projects->getProjectAccessRules(project_id: $id, accept_language: 'en');
$viewPosts = null;
foreach ($choices->getData() as $rule) {
    if ($rule->getName() === ProjectRuleName::POST_PROJECT_PUBLICATION_INDEX) {
        $viewPosts = $rule;
        break;
    }
}
if ($viewPosts === null) {
    throw new RuntimeException('View posts is unavailable for this project');
}
$invitation = $projects->createProjectInvitation(
    id: $id,
    create_project_invitation_request: new CreateProjectInvitationRequest([
        'email' => 'colleague@example.test',
        'rule_names' => [$viewPosts->getName()],
    ]),
);
[$page, , $listHeaders] = $projects->getProjectsWithHttpInfo(sort: 'position:asc,name:asc', limit: 10);
$orderVersion = array_change_key_case($listHeaders)['x-order-version'][0];
if ($page->getPagination()->getNext() !== null) {
    $more = $projects->getProjects(before: $page->getPagination()->getNext());
}
```

PATCH preserves omitted settings. Set both hashtag limits to `null` to clear them.
List entries are `ProjectSummary` objects. Individual `Project` responses include
`settings`. To reorder projects, send `previous_index`, `current_index` and
`order_version` together. Use zero-based indices in the full list for one
status and copy `X-Order-Version` from that list. Reload the order on 409.

For a POST retry within 24 hours, reuse the same idempotency key and body.
For edits, preserve the quotes in the project ETag. Reload and review the
project on 412. Use the stable error `code` for application logic and each
`errors[].field` path to show a localized message. Include `X-Request-ID`
in reports. Catch `Postmypost\RestSdk\V5\ApiException` and call `getResponseObject()` for a structured API error.

The access rules list is specific to the project and caller. Use `'ru'` for
Russian titles or omit the language for English. Display `title` and submit
the selected `name`. Including its `parent_name` would grant broader access.

An invitation with status `pending` awaits signup. A `granted` invitation gives
a registered user immediate access. Only pending invitations can be cancelled.

For the next page, send only `before` with `pagination.next`. To go back, send
only `after` with `pagination.previous`. Keep the project ID in the member list path.
To leave a project, find your membership in `getProjectMembers(id: $id)`.
Pass its `id` as `member_id` and its current `version` in double quotes as
`if_match`. Owners must transfer ownership first.

```php
$projects->removeProjectMember(
    id: $id, member_id: $membership->getId(), if_match: '"' . $membership->getVersion() . '"',
);
```

### Module requests

The following calls use the same configuration and an existing project.
Use IDs for resources visible to the current user. History also requires
ownership or publication moderation rights.

```php
use Postmypost\RestSdk\V5\Api;

$documents = (new Api\PixtaApi(null, $config))->getPixtaDocuments(project_id: 12);
$places = (new Api\LocationApi(null, $config))->getLocations(project_id: 12);
$comments = (new Api\DiscussionApi(null, $config))->getDiscussionComments(
    project_id: 12, publication_id: 42,
);
$publications = new Api\PublicationsApi(null, $config);
$history = $publications->getPublicationHistory(id: 42, limit: 10);
if ($history->getPagination()->getNext() !== null) {
    $more = $publications->getPublicationHistory(id: 42, before: $history->getPagination()->getNext());
}
```

For guest previews, configure a separate `PublicationsApi` with the private
link fragment as its Bearer token. Call `getSharedPublication(id: 42)`
without adding the key to the URL.

For regeneration, see `scripts/sdk/README.md` in the OpenAPI repository.
Run the offline test with `vendor/bin/phpunit test/Api/V5ProjectsTest.php`.

To check the local Go API with its disposable test fixtures, run the optional
integration test. It creates a temporary project, retries the same request,
checks conditional edits and validation errors, then deletes the project.

```sh
POSTMYPOST_V5_SMOKE_URL=http://127.0.0.1:18490/v5 API_TOKEN=local-user-1 \
  vendor/bin/phpunit test/Api/V5LiveTest.php
```

If PHP runs inside Docker Desktop and Go runs on the host, also set
`POSTMYPOST_V5_DOCKER=1` to connect through `host.docker.internal`.

## Usage Example

### Scheduling publication

```php
<?php

require_once(__DIR__ . '/../vendor/autoload.php');

use GuzzleHttp\Client;
use Postmypost\RestSdk\Api\PublicationsApi;
use Postmypost\RestSdk\Configuration;
use Postmypost\RestSdk\Model\CreatePublicationRequest;
use Postmypost\RestSdk\Model\PublicationDetailEditRequest;
use Postmypost\RestSdk\Model\PublicationDetailPublicationTypeEnum;
use Postmypost\RestSdk\Model\PublicationStatusEnumEdit;

// Set your API access token and project ID
$accessToken = 'YOUR_ACCESS_TOKEN';
$projectId = 123456;

// Set up HTTP client and configuration
$client = new Client();
$config = Configuration::getDefaultConfiguration()->setAccessToken($accessToken);
$publicationsApi = new PublicationsApi($client, $config);

// Build the publication request object
$publicationRequest = new CreatePublicationRequest([
    'project_id' => $projectId,
    'post_at' => new DateTime('2025-06-30T12:00:00+00:00'), // Publication time (UTC)
    'account_ids' => [111111, 222222], // Example account IDs
    'publication_status' => PublicationStatusEnumEdit::NUMBER_PENDING_PUBLICATION,
    'details' => [
        new PublicationDetailEditRequest([
            'account_id' => 111111,
            'publication_type' => PublicationDetailPublicationTypeEnum::NUMBER_POST,
            'content' => 'Check out our new product launch! #newproduct #launch',
            'file_ids' => [42516053],
        ]),
        new PublicationDetailEditRequest([
            'account_id' => 222222,
            'publication_type' => PublicationDetailPublicationTypeEnum::NUMBER_POST,
            'link' => 'https://example.com/new-product',
        ]),
    ]
]);

try {
    $response = $publicationsApi->createPublication($publicationRequest);
    echo "Publication created successfully!\n";
    echo "  Publication ID: " . $response->getId() . "\n";
} catch (Exception $e) {
    echo "Error while creating publication: ", $e->getMessage(), PHP_EOL;
}
```

See more examples in the [examples](examples/) folder and in the documentation.

### Available APIs

| API                                            | Description                                                                    |
|------------------------------------------------|--------------------------------------------------------------------------------|
| [AccountsApi](docs/Api/AccountsApi.md)         | Retrieve a list of all accounts associated with the specified project          |
| [AnalyticsApi](docs/Api/AnalyticsApi.md)       | Retrieve account metrics and post analytics for a specified period             |
| [ChannelsApi](docs/Api/ChannelsApi.md)         | Retrieve a list of all available channels in the system                        |
| [ProjectsApi](docs/Api/ProjectsApi.md)         | Retrieve a list of all projects available for your account                     |
| [PublicationsApi](docs/Api/PublicationsApi.md) | Create, update, delete, and retrieve publications                              |
| [RubricsApi](docs/Api/RubricsApi.md)           | Retrieve a list of all available rubrics associated with the specified project |
| [TimezonesApi](docs/Api/TimezonesApi.md)       | Retrieve a list of all timezones available in the system                       |
| [UploadApi](docs/Api/UploadApi.md)             | Initialize, complete, and check status of file uploads                         |

## Documentation

* [Full API Docs](https://help.postmypost.io/docs/api)
* [OpenAPI Specification](https://github.com/postmypost/openapi)

### Why choose Postmypost?

* 100% official and secure integrations
* No risk of account blocking
* Trusted by thousands of SMM professionals
* Powerful automation and analytics
* Responsive support and clear docs

*Postmypost is recommended for agencies, businesses, and creators who want the safest, most reliable way to automate and
scale their social media presence.*

## Support

* Email: [support@postmypost.io](mailto:support@postmypost.io)
