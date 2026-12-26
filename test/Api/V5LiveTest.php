<?php

namespace Postmypost\RestSdk\Test\Api;

use GuzzleHttp\Client;
use PHPUnit\Framework\TestCase;
use Postmypost\RestSdk\V5\Api\ProjectsApi;
use Postmypost\RestSdk\V5\Api\ReferenceApi;
use Postmypost\RestSdk\V5\ApiException;
use Postmypost\RestSdk\V5\Configuration;
use Postmypost\RestSdk\V5\Model\CreateProjectRequest;
use Postmypost\RestSdk\V5\Model\ProjectSettingsPatch;
use Postmypost\RestSdk\V5\Model\ProjectSummary;
use Postmypost\RestSdk\V5\Model\UpdateProjectRequest;

class V5LiveTest extends TestCase
{
    public function testLocalProjectLifecycle(): void
    {
        $host = getenv('POSTMYPOST_V5_SMOKE_URL');
        if (!$host) {
            self::markTestSkipped('Set the local v5 smoke URL');
        }
        self::assertMatchesRegularExpression('~^http://127\.0\.0\.1:[1-9][0-9]{0,4}/v5$~D', $host);
        self::assertTrue(getenv('API_TOKEN') === 'local-user-1', 'Use the local fixture token');
        $curl = [CURLOPT_PROXY => ''];
        if (getenv('POSTMYPOST_V5_DOCKER') === '1') {
            // Docker Desktop can reach the host's loopback through this alias.
            $port = parse_url($host, PHP_URL_PORT);
            $curl[CURLOPT_CONNECT_TO] = ["127.0.0.1:$port:host.docker.internal:$port"];
        }
        $client = new Client(['timeout' => 10, 'allow_redirects' => false, 'curl' => $curl]);
        $config = (new Configuration())->setHost($host)->setAccessToken(getenv('API_TOKEN'));
        [$zones, , $headers] = (new ReferenceApi($client, $config))->getTimezonesWithHttpInfo(id: 302);
        self::assertSame(5.75, $zones->getData()[0]->getUtcOffset());
        self::assertNotEmpty(array_change_key_case($headers)['x-request-id'][0]);

        $projects = new ProjectsApi($client, $config);
        $key = bin2hex(random_bytes(16));
        $input = new CreateProjectRequest([
            'name' => 'PhpSDK' . substr($key, 0, 8),
            'timezone_id' => $zones->getData()[0]->getId(),
        ]);
        $ids = [];
        try {
            for ($attempt = 0; $attempt < 2; $attempt++) {
                $created = $projects->createProject(create_project_request: $input, idempotency_key: $key);
                self::assertSame($input->getName(), $created->getName());
                $ids[$created->getId()] = true;
            }
            self::assertCount(1, $ids);
            $id = array_key_first($ids);
            [$page, , $listHeaders] = $projects->getProjectsWithHttpInfo(id: $id);
            self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/i', array_change_key_case($listHeaders)['x-order-version'][0]);
            self::assertInstanceOf(ProjectSummary::class, $page->getData()[0]);
            [, , $detailHeaders] = $projects->getProjectWithHttpInfo(id: $id);
            $etag = array_change_key_case($detailHeaders)['etag'][0];
            self::assertMatchesRegularExpression('/^".+"$/', $etag);
            [$changed, , $resultHeaders] = $projects->updateProjectWithHttpInfo(
                id: $id, update_project_request: new UpdateProjectRequest(['color' => 7]), if_match: $etag,
            );
            self::assertSame(7, $changed->getColor());
            self::assertNotSame($etag, array_change_key_case($resultHeaders)['etag'][0]);
            try {
                $projects->updateProject(id: $id, update_project_request: new UpdateProjectRequest(['color' => 8]), if_match: $etag);
                self::fail('Expected a stale version error');
            } catch (ApiException $e) {
                self::assertSame(412, $e->getCode());
                self::assertSame('precondition_failed', $e->getResponseObject()->getCode());
            }
            try {
                $projects->updateProject(id: $id, accept_language: 'ru', update_project_request: new UpdateProjectRequest([
                    'settings' => new ProjectSettingsPatch(['hashtag_min' => 3, 'hashtag_max' => 2]),
                ]));
                self::fail('Expected a validation error');
            } catch (ApiException $e) {
                self::assertSame(422, $e->getCode());
                self::assertSame('validation_failed', $e->getResponseObject()->getCode());
                self::assertSame('settings.hashtag_max', $e->getResponseObject()->getErrors()[0]->getField());
            }
        } finally {
            foreach (array_keys($ids) as $id) {
                $projects->deleteProject(id: $id);
            }
        }
        self::assertSame([], $projects->getProjects(name: $input->getName())->getData());
    }
}
