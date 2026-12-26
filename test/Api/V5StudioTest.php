<?php

namespace Postmypost\RestSdk\Test\Api;

use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Postmypost\RestSdk\V5\Api\StudioContentApi;
use Postmypost\RestSdk\V5\Api\StudioMediaApi;
use Postmypost\RestSdk\V5\Model\StudioMediaCreate;
use Postmypost\RestSdk\V5\Model\StudioPublicationCreate;
use Postmypost\RestSdk\V5\Model\StudioPublicationInstagramInput;
use Postmypost\RestSdk\V5\Model\StudioPublicationMediaInput;
use Postmypost\RestSdk\V5\Model\StudioPublicationPatch;
use Postmypost\RestSdk\V5\Model\StudioPublicationVariantInput;

final class V5StudioTest extends TestCase
{
    public function testPublicationRequests(): void
    {
        $api = new StudioContentApi();
        $variant = new StudioPublicationVariantInput([
            'account_ids' => [12], 'format' => 'short_video',
            'media' => [new StudioPublicationMediaInput(['file_id' => 23, 'cover_file_id' => null])],
            'instagram' => new StudioPublicationInstagramInput(['share_to_feed' => false]),
            'ai_generated' => false,
        ]);
        $create = $api->studioContentCreateRequest(new StudioPublicationCreate([
            'project_id' => 1, 'post_at' => new \DateTime('2030-01-18T12:30:15+03:00'), 'variants' => [$variant],
        ]));
        $move = $api->studioContentUpdateRequest(new StudioPublicationPatch([
            'publication_id' => 33, 'post_at' => new \DateTime('2030-01-19T12:30:15+03:00'),
        ]));
        $change = $api->studioContentUpdateRequest(new StudioPublicationPatch([
            'publication_id' => 33, 'internal_name' => null,
        ]));
        self::assertSame('/v5/studio.content.create', $create->getUri()->getPath());
        self::assertSame('/v5/studio.content.update', $change->getUri()->getPath());
        self::assertSame('POST', $create->getMethod());
        self::assertSame('POST', $change->getMethod());
        self::assertJsonStringEqualsJsonString(
            '{"project_id":1,"post_at":"2030-01-18T12:30:15+03:00","variants":[{"account_ids":[12],"format":"short_video","media":[{"file_id":23,"cover_file_id":null}],"instagram":{"share_to_feed":false},"ai_generated":false}]}',
            (string) $create->getBody()
        );
        self::assertJsonStringEqualsJsonString(
            '{"publication_id":33,"post_at":"2030-01-19T12:30:15+03:00"}',
            (string) $move->getBody()
        );
        self::assertJsonStringEqualsJsonString('{"publication_id":33,"internal_name":null}', (string) $change->getBody());
    }

    public function testMissingPublicationDateIsInvalid(): void
    {
        $draft = new StudioPublicationCreate(['project_id' => 1, 'variants' => [
            new StudioPublicationVariantInput(['account_ids' => [12], 'text' => 'Hello']),
        ]]);
        self::assertFalse($draft->valid());
    }

    public function testPublicationDateCannotBeNullOnCreate(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('post_at');
        new StudioPublicationCreate(['project_id' => 1, 'post_at' => null]);
    }

    public function testPublicationDateCannotBeCleared(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('post_at');
        new StudioPublicationPatch(['publication_id' => 33, 'post_at' => null, 'internal_name' => 'Hello']);
    }

    public function testObsoleteDateOnCreationIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('planned_for');
        new StudioPublicationCreate([
            'project_id' => 1, 'post_at' => new \DateTime('2030-01-18T12:30:15+03:00'),
            'variants' => [new StudioPublicationVariantInput(['account_ids' => [12], 'text' => 'Hello'])],
            'internal_name' => 'Hello', 'planned_for' => new \DateTime('2030-01-19T12:30:15+03:00'),
        ]);
    }

    public function testObsoleteDateOnUpdateIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('planned_for');
        new StudioPublicationPatch([
            'publication_id' => 33, 'internal_name' => 'Hello', 'planned_for' => new \DateTime('2030-01-19T12:30:15+03:00'),
        ]);
    }

    public function testArrayAccessCannotBypassDateValidation(): void
    {
        $date = new \DateTime('2030-01-18T12:30:15+03:00');
        $accepted = [];
        foreach ([new StudioPublicationCreate(), new StudioPublicationPatch(['publication_id' => 33])] as $model) {
            foreach (['post_at' => null, 'planned_for' => $date] as $field => $invalid) {
                $model['post_at'] = $date;
                try {
                    $model[$field] = $invalid;
                    $accepted[] = get_class($model) . ' accepted ' . $field;
                    continue;
                } catch (\InvalidArgumentException $error) {
                    self::assertStringContainsString($field, $error->getMessage());
                }
                self::assertSame($date, $model->getPostAt());
            }
        }
        self::assertSame([], $accepted);
    }

    public function testMediaCreate(): void
    {
        $input = ['project_id' => 7, 'source_file_id' => 41, 'cover_file_id' => 42];
        $created = ['file_id' => 43] + $input;
        $handler = new MockHandler([new Response(201, ['Content-Type' => 'application/json'], json_encode($created))]);
        $api = new StudioMediaApi(new Client(['handler' => HandlerStack::create($handler)]));
        $file = $api->studioMediaCreate(new StudioMediaCreate($input), null, 'video-cover-41-42');
        $request = $handler->getLastRequest();
        self::assertSame('/v5/studio.media.create', $request->getUri()->getPath());
        self::assertSame('POST', $request->getMethod());
        self::assertSame('video-cover-41-42', $request->getHeaderLine('Idempotency-Key'));
        self::assertJsonStringEqualsJsonString(json_encode($input), (string) $request->getBody());
        self::assertSame(43, $file->getFileId());
        self::assertSame(41, $file->getSourceFileId());
        self::assertSame(42, $file->getCoverFileId());
    }
}
