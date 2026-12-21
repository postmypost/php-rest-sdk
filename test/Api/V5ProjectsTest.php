<?php

namespace Postmypost\RestSdk\Test\Api;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Postmypost\RestSdk\V5\Api\ProjectsApi;
use Postmypost\RestSdk\V5\Configuration;
use Postmypost\RestSdk\V5\Model\CreateProjectRequest;
use Postmypost\RestSdk\V5\Model\ProjectSettings;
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
        $pages = ['page' => 1, 'per_page' => 10, 'total_pages' => 1, 'total_count' => 1,
                  'prev' => null, 'next' => null];
        $handler = new MockHandler([
            new Response(201, [], json_encode($project)),
            new Response(200, [], json_encode(['data' => [$project], 'pages' => $pages])),
            new Response(200, [], json_encode($project)),
            new Response(200, [], json_encode($project)),
            new Response(200, [], json_encode($settings)),
        ]);
        $api = new ProjectsApi(new Client(['handler' => $handler]), $config);

        $created = $api->createProject(new CreateProjectRequest($input));
        $create = $handler->getLastRequest();
        self::assertSame('POST', $create->getMethod());
        self::assertSame($host . '/projects', (string) $create->getUri());
        self::assertSame('Bearer local-test', $create->getHeaderLine('Authorization'));
        self::assertSame($input, json_decode((string) $create->getBody(), true));

        $result = $api->getProjects('-id', 1, 10);
        $list = $handler->getLastRequest();
        self::assertSame('GET', $list->getMethod());
        self::assertSame($host . '/projects?sort=-id&page=1&per_page=10&status=1', (string) $list->getUri());
        self::assertSame('Bearer local-test', $list->getHeaderLine('Authorization'));
        self::assertSame(1, $created->getId());
        self::assertEquals([$created], $result->getData());
        self::assertTrue($result->getPages()->valid());
        self::assertNull($result->getPages()->getNext());
        self::assertNull($result->getPages()->getPrev());

        $api->updateProject(1, new UpdateProjectRequest(['color' => 0]));
        $edit = $handler->getLastRequest();
        self::assertSame('PATCH', $edit->getMethod());
        self::assertSame(['color' => 0], json_decode((string) $edit->getBody(), true));

        $api->updateProject(1, new UpdateProjectRequest(['avatar_file_id' => null]));
        $clear = $handler->getLastRequest();
        self::assertSame(['avatar_file_id' => null], json_decode((string) $clear->getBody(), true));

        $saved = $api->updateProjectSettings(1, new ProjectSettings($settings));
        $save = $handler->getLastRequest();
        self::assertSame('PUT', $save->getMethod());
        self::assertSame($settings, json_decode((string) $save->getBody(), true));
        self::assertTrue($saved->valid());
    }
}
