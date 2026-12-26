<?php

namespace Postmypost\RestSdk\Test\Api;

use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Postmypost\RestSdk\V5\Api;
use Postmypost\RestSdk\V5\Api\ProjectsApi;
use Postmypost\RestSdk\V5\Api\ReferenceApi;
use Postmypost\RestSdk\V5\ApiException;
use Postmypost\RestSdk\V5\Configuration;
use Postmypost\RestSdk\V5\Model\ProjectSummary;
use Postmypost\RestSdk\V5\Model\CreateProjectRequest;
use Postmypost\RestSdk\V5\Model\CreateProjectInvitationRequest;
use Postmypost\RestSdk\V5\Model\CreateTaskBoardRequest;
use Postmypost\RestSdk\V5\Model\ProjectRuleName;
use Postmypost\RestSdk\V5\Model\ProjectSettingsPatch;
use Postmypost\RestSdk\V5\Model\UpdateProjectRequest;

class V5ProjectsTest extends TestCase
{
    public function testCreateAndList(): void
    {
        $host = 'http://127.0.0.1:18090/v5';
        $config = (new Configuration())->setHost($host)->setAccessToken('local-test');
        $input = ['name' => 'Preview', 'timezone_id' => 528];
        $project = $input + ['id' => 1, 'color' => 0, 'avatar_file_id' => null, 'status' => 1,
                            'position' => 0, 'owner_id' => 1, 'access_id' => 1, 'access_type' => 1];
        $settings = ['publication_time' => '12:30:00', 'substitute_hashtag_publication' => 0,
                     'substitute_hashtag_comment' => 0, 'hashtag_random' => 0, 'substitute_location_rule' => 0,
                     'hashtag_min' => null, 'hashtag_max' => null];
        $detail = $project + ['settings' => $settings];
        $order = str_repeat('a', 64);
        $pagination = ['next' => null, 'previous' => null];
        $handler = new MockHandler([
            new Response(201, ['Etag' => '"v1"'], json_encode($detail)),
            new Response(200, ['X-Order-Version' => $order], json_encode(['data' => [$project], 'pagination' => $pagination])),
            new Response(200, [], json_encode($detail)),
            new Response(200, [], json_encode($detail)),
            new Response(200, [], json_encode($detail)),
            new Response(200, [], json_encode($detail)),
        ]);
        $api = new ProjectsApi(new Client(['handler' => $handler]), $config);

        [$created, , $headers] = $api->createProjectWithHttpInfo(
            create_project_request: new CreateProjectRequest($input), idempotency_key: 'create-1', accept_language: 'ru',
        );
        $create = $handler->getLastRequest();
        self::assertSame('POST', $create->getMethod());
        self::assertSame('create-1', $create->getHeaderLine('Idempotency-Key'));
        self::assertSame('ru', $create->getHeaderLine('Accept-Language'));
        self::assertSame($host . '/projects', (string) $create->getUri());
        self::assertSame('Bearer local-test', $create->getHeaderLine('Authorization'));
        self::assertSame($input, json_decode((string) $create->getBody(), true));

        [$result, , $listHeaders] = $api->getProjectsWithHttpInfo(sort: 'name:asc,id:desc', limit: 10);
        $list = $handler->getLastRequest();
        self::assertSame('GET', $list->getMethod());
        self::assertSame($host . '/projects?sort=name:asc,id:desc&limit=10', rawurldecode((string) $list->getUri()));
        self::assertSame('Bearer local-test', $list->getHeaderLine('Authorization'));
        self::assertSame(1, $created->getId());
        self::assertSame($order, $listHeaders['X-Order-Version'][0]);
        self::assertTrue($created->getSettings()->valid());
        self::assertInstanceOf(ProjectSummary::class, $result->getData()[0]);
        self::assertEquals($project, json_decode(json_encode($result->getData()[0]), true));
        self::assertTrue($result->getPagination()->valid());
        self::assertNull($result->getPagination()->getNext());
        self::assertNull($result->getPagination()->getPrevious());

        $api->updateProject(id: 1, update_project_request: new UpdateProjectRequest(['color' => 0]),
            if_match: $headers['Etag'][0]);
        $edit = $handler->getLastRequest();
        self::assertSame('PATCH', $edit->getMethod());
        self::assertSame('"v1"', $edit->getHeaderLine('If-Match'));
        self::assertSame(['color' => 0], json_decode((string) $edit->getBody(), true));

        $api->updateProject(1, new UpdateProjectRequest(['avatar_file_id' => null]));
        $clear = $handler->getLastRequest();
        self::assertSame(['avatar_file_id' => null], json_decode((string) $clear->getBody(), true));

        $api->updateProject(1, new UpdateProjectRequest([
            'settings' => new ProjectSettingsPatch(['hashtag_min' => 0]),
        ]));
        self::assertSame(['settings' => ['hashtag_min' => 0]],
            json_decode((string) $handler->getLastRequest()->getBody(), true));

        $limits = ['hashtag_min' => null, 'hashtag_max' => null];
        $saved = $api->updateProject(1, new UpdateProjectRequest([
            'settings' => new ProjectSettingsPatch($limits),
            'previous_index' => 1,
            'current_index' => 0,
            'order_version' => $order,
        ]));
        $save = $handler->getLastRequest();
        self::assertSame('PATCH', $save->getMethod());
        self::assertSame($host . '/projects/1', (string) $save->getUri());
        self::assertSame(['settings' => $limits, 'previous_index' => 1, 'current_index' => 0, 'order_version' => $order],
            json_decode((string) $save->getBody(), true));
        self::assertTrue($saved->getSettings()->valid());
        self::assertNull($saved->getSettings()->getHashtagMin());
    }

    public function testProjectMembersAndStandaloneCursors(): void
    {
        $host = 'http://127.0.0.1:18090/v5';
        $config = (new Configuration())->setHost($host)->setAccessToken('local-test');
        $member = ['project_id' => 12, 'id' => 23, 'user_id' => 2, 'name' => 'User 2',
                   'version' => str_repeat('a', 64),
                   'access_type' => 2, 'user_type' => 1, 'rule_names' => ['postProjectPublicationIndex']];
        $pagination = ['next' => 'next.cursor', 'previous' => 'prev.cursor'];
        $handler = new MockHandler();
        foreach ([[$member], [], [], [], []] as $data) {
            $handler->append(new Response(200, [], json_encode(compact('data', 'pagination'))));
        }
        $api = new ProjectsApi(new Client(['handler' => $handler]), $config);
        $url = static fn() => rawurldecode((string) $handler->getLastRequest()->getUri());
        $page = $api->getProjectMembers(12, limit: 10);
        self::assertSame(12, $page->getData()[0]->getProjectId());
        self::assertSame($host . '/projects/12/members?limit=10', $url());
        $api->getProjectMembers(12, before: $page->getPagination()->getNext());
        self::assertSame($host . '/projects/12/members?before=next.cursor', $url());
        $api->getProjectMembers(12, after: $page->getPagination()->getPrevious());
        self::assertSame($host . '/projects/12/members?after=prev.cursor', $url());
        $api->getProjects(before: 'next.cursor');
        self::assertSame($host . '/projects?before=next.cursor', $url());
        $api->getProjects(after: 'prev.cursor');
        self::assertSame($host . '/projects?after=prev.cursor', $url());
        $handler->append(new Response(204));
        $record = $page->getData()[0];
        $api->removeProjectMember(id: 12, member_id: $record->getId(), if_match: '"' . $record->getVersion() . '"');
        self::assertSame('"' . $member['version'] . '"', $handler->getLastRequest()->getHeaderLine('If-Match'));
        self::assertSame('DELETE', $handler->getLastRequest()->getMethod());
        self::assertSame($host . '/projects/12/members/23', $url());
    }

    public function testInvitations(): void
    {
        $host = 'http://127.0.0.1:18090/v5';
        $url = $host . '/projects/12/invitations';
        $config = (new Configuration())->setHost($host)->setAccessToken('local-test');
        $input = ['email' => 'colleague@example.test', 'rule_names' => ['postProjectPublicationIndex']];
        $pending = $input + ['id' => 23, 'project_id' => 12, 'status' => 'pending', 'user_type' => 1, 'user_id' => null];
        $page = ['data' => [$pending], 'pagination' => ['next' => null, 'previous' => null]];
        $handler = new MockHandler([
            new Response(201, [], json_encode($pending)),
            new Response(200, [], json_encode($page)),
            new Response(204),
        ]);
        $api = new ProjectsApi(new Client(['handler' => $handler]), $config);

        $invite = $api->createProjectInvitation(12, new CreateProjectInvitationRequest($input));
        self::assertSame($url, (string) $handler->getLastRequest()->getUri());
        self::assertSame('POST', $handler->getLastRequest()->getMethod());
        self::assertSame($input, json_decode((string) $handler->getLastRequest()->getBody(), true));
        self::assertTrue($invite->valid());
        self::assertNull($invite->getUserId());

        $response = $api->getProjectInvitations(12, before: 'next.cursor');
        self::assertEquals([$invite], $response->getData());
        self::assertSame($url . '?before=next.cursor', (string) $handler->getLastRequest()->getUri());

        $api->cancelProjectInvitation(12, $invite->getId());
        self::assertSame('DELETE', $handler->getLastRequest()->getMethod());
        self::assertSame($url . '/23', (string) $handler->getLastRequest()->getUri());
    }

    public function testInviteWithSelectedAccessRule(): void
    {
        $host = 'http://127.0.0.1:18090/v5';
        $config = (new Configuration())->setHost($host)->setAccessToken('local-test');
        $choices = ['data' => [
            ['name' => 'postProjectPublicationModeration', 'group' => 'general', 'title' => 'Управление публикациями'],
            ['name' => 'postProjectPublicationIndex', 'group' => 'general', 'title' => 'Просмотр публикаций',
             'parent_name' => 'postProjectPublicationModeration'],
        ]];
        $input = ['email' => 'colleague@example.test', 'rule_names' => ['postProjectPublicationIndex']];
        $pending = $input + ['id' => 23, 'project_id' => 12, 'status' => 'pending', 'user_type' => 1, 'user_id' => null];
        $handler = new MockHandler([
            new Response(200, [], json_encode($choices)),
            new Response(200, [], json_encode($choices)),
            new Response(201, [], json_encode($pending)),
        ]);
        $api = new ProjectsApi(new Client(['handler' => $handler]), $config);

        $api->getProjectAccessRules(project_id: 12);
        self::assertFalse($handler->getLastRequest()->hasHeader('Accept-Language'));
        $rules = $api->getProjectAccessRules(project_id: 12, accept_language: 'ru')->getData();
        $request = $handler->getLastRequest();
        self::assertSame('GET', $request->getMethod());
        self::assertSame($host . '/access-rules?project_id=12', (string) $request->getUri());
        self::assertSame('ru', $request->getHeaderLine('Accept-Language'));
        self::assertNull($rules[0]->getParentName());
        self::assertSame(ProjectRuleName::POST_PROJECT_PUBLICATION_INDEX, $rules[1]->getName());
        self::assertSame('Просмотр публикаций', $rules[1]->getTitle());
        self::assertSame(ProjectRuleName::POST_PROJECT_PUBLICATION_MODERATION, $rules[1]->getParentName());

        $api->createProjectInvitation(12, new CreateProjectInvitationRequest([
            'email' => $input['email'], 'rule_names' => [$rules[1]->getName()],
        ]));
        self::assertSame($input, json_decode((string) $handler->getLastRequest()->getBody(), true));
    }

    public function testTimezonesAndFieldErrors(): void
    {
        $host = 'http://127.0.0.1:18090/v5';
        $config = (new Configuration())->setHost($host)->setAccessToken('local-test');
        $page = ['data' => [['id' => 1, 'name' => 'Asia/Kathmandu', 'utc_offset' => 5.75]],
                 'pagination' => ['next' => 'next.cursor', 'previous' => null]];
        $error = ['name' => 'UnprocessableEntityError', 'code' => 'validation_failed', 'status' => 422,
                  'message' => 'Validation failed.', 'errors' => [
                      ['field' => 'settings.hashtag_max', 'code' => 'max', 'message' => 'Too large.', 'params' => ['max' => 30]],
                  ]];
        $handler = new MockHandler([
            new Response(200, ['X-Request-Id' => 'req-1'], json_encode($page)),
            new Response(200, [], json_encode($page)),
            new Response(422, ['Content-Type' => 'application/json'], json_encode($error)),
        ]);
        $client = new Client(['handler' => HandlerStack::create($handler)]);
        $zones = new ReferenceApi($client, $config);
        [$first, , $headers] = $zones->getTimezonesWithHttpInfo(name: 'Asia', limit: 1);
        self::assertSame('req-1', $headers['X-Request-Id'][0]);
        self::assertSame(5.75, $first->getData()[0]->getUtcOffset());
        $zones->getTimezones(before: $first->getPagination()->getNext());
        self::assertSame($host . '/reference/timezones?before=next.cursor', (string) $handler->getLastRequest()->getUri());
        try {
            (new ProjectsApi($client, $config))->updateProject(id: 1, update_project_request: new UpdateProjectRequest(['color' => 1]));
            self::fail('Expected an API exception');
        } catch (ApiException $e) {
            self::assertEquals($error, json_decode(json_encode($e->getResponseObject()), true));
        }
    }

    public function testInitializeBoard(): void
    {
        $host = 'http://127.0.0.1:18090/v5';
        $config = (new Configuration())->setHost($host)->setAccessToken('local-test');
        $board = new CreateTaskBoardRequest(['project_id' => 12, 'initialize' => true]);
        self::assertTrue($board->valid());
        $request = (new Api\TasksApi(null, $config))->createTaskBoardRequest($board);
        self::assertSame('POST', $request->getMethod());
        self::assertSame($host . '/tasks/boards', (string) $request->getUri());
        $body = json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(12, $body['project_id']);
        self::assertTrue($body['initialize']);
        $this->expectException(\InvalidArgumentException::class);
        $board->setInitialize(false);
    }

    public function testModuleRoutes(): void
    {
        $host = 'http://127.0.0.1:18090/v5';
        $config = (new Configuration())->setHost($host)->setAccessToken('local-test');
        $project = ['project_id' => 12];
        $runId = '0123456789abcdef01234567';
        $cases = [
            [Api\AccountsApi::class, 'getAccounts', $project, '/accounts?project_id=12'],
            [Api\AutomationApi::class, 'getAutomationRun', ['id' => $runId], '/automation/runs/' . $runId],
            [Api\DiscussionApi::class, 'getDiscussionComments', $project + ['task_id' => 7], '/discussion/comments?project_id=12&task_id=7'],
            [Api\DiscussionApi::class, 'markDiscussionRead', ['id' => 9], '/discussion/comments/9/read', 'PUT'],
            [Api\LocationApi::class, 'getLocations', $project, '/location/places?project_id=12'],
            [Api\LocationApi::class, 'getLocationRules', $project, '/location/rules?project_id=12'],
            [Api\LocationApi::class, 'getLocationSuggestions', $project + ['q' => 'Park'], '/location/suggestions?project_id=12&q=Park'],
            [Api\MediaApi::class, 'getFile', ['id' => 88], '/media/files/88'],
            [Api\ModulesApi::class, 'getModules', [], '/modules/catalog'],
            [Api\ModulesApi::class, 'getProjectModules', $project, '/modules/connections?project_id=12'],
            [Api\NotificationsApi::class, 'getNotificationRules', $project, '/notifications/recipients?project_id=12'],
            [Api\PixtaApi::class, 'getPixtaDocuments', $project, '/pixta/documents?project_id=12'],
            [Api\PixtaApi::class, 'getPixtaTemplates', ['before' => 'next.cursor'], '/pixta/templates?before=next.cursor'],
            [Api\PixtaApi::class, 'getPixtaExport', ['id' => 7], '/pixta/exports/7'],
            [Api\PlanningApi::class, 'getPublicationCalendar', $project, '/planning/calendar?project_id=12'],
            [Api\PublicationsApi::class, 'getPublicationHistory', ['id' => 42], '/publications/42/history'],
            [Api\PublicationsApi::class, 'getPublicationHistory', ['id' => 42, 'before' => 'next.cursor'], '/publications/42/history?before=next.cursor'],
            [Api\PublicationsApi::class, 'getPublicationPreview', ['id' => 42], '/publications/42/preview'],
            [Api\PublishingApi::class, 'getTagRules', $project, '/publishing/rules/hashtags?project_id=12'],
            [Api\SettingsApi::class, 'getQuickAnswers', $project, '/settings/quick-answers?project_id=12'],
            [Api\SocialApi::class, 'getMentionSuggestions', ['account_id' => 3, 'q' => 'VK'], '/social/mention-suggestions?account_id=3&q=VK'],
            [Api\TasksApi::class, 'getTaskSteps', $project + ['board_id' => 6], '/tasks/columns?project_id=12&board_id=6'],
            [Api\TasksApi::class, 'getTasks', $project + ['board_id' => 6, 'step_id' => 8], '/tasks/cards?project_id=12&board_id=6&step_id=8'],
            [Api\WidgetsApi::class, 'getWidgets', [], '/widgets/catalog'],
            [Api\WidgetsApi::class, 'getProjectWidgets', $project, '/widgets/placements?project_id=12'],
        ];
        foreach ($cases as $case) {
            [$api, $operation, $args, $path] = $case;
            $request = (new $api(null, $config))->{$operation . 'Request'}(...$args);
            self::assertSame($case[4] ?? 'GET', $request->getMethod(), $operation);
            self::assertSame($host . $path, (string) $request->getUri(), $operation);
            self::assertSame('Bearer local-test', $request->getHeaderLine('Authorization'), $operation);
        }

        $key = str_repeat('a_-1', 8);
        $guest = (new Configuration())->setHost($host)->setAccessToken($key);
        $request = (new Api\PublicationsApi(null, $guest))->getSharedPublicationRequest(id: 42);
        self::assertSame($host . '/publications/42/shared-preview', (string) $request->getUri());
        self::assertSame('Bearer ' . $key, $request->getHeaderLine('Authorization'));
    }
}
