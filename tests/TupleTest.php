<?php declare(strict_types=1);

namespace OpenApiToPsl\Tests;

use Closure;
use OpenApiToPsl\Diagnostics;
use OpenApiToPsl\Generation\PhpTemplate\OpenApiTupleType;
use OpenApiToPsl\Result;
use PHPUnit\Framework\TestCase;
use Psl\Type;

final class TupleTest extends TestCase
{
    private const string FIXTURE_NAMESPACE = 'OpenApiToPsl\Tests\TupleFixture';

    #[\Override]
    public static function setUpBeforeClass(): void {
        $generated = Fixture::generate('tuples.yaml', self::FIXTURE_NAMESPACE);
        self::assertSame([], Diagnostics::errorsOf([$generated]));
        self::assertTrue($generated->ok);
        $file = tmpfile();
        self::assertIsResource($file);
        $source = $generated->data['source'];
        self::assertSame(strlen($source), fwrite($file, $source));
        $meta = stream_get_meta_data($file);
        require $meta['uri'];
        fclose($file);
    }

    public function test_closed_tuples_only_check_positions_that_are_present(): void {
        $validate = self::validator('validateTuplesRequestBody');
        self::assertSame([], $validate([]));
        self::assertSame(['x'], $validate(['x']));
        self::assertSame(['x', false], $validate(['x', false]));
        self::assertNull($validate(['x', 'false']));
        self::assertNull($validate(['x', false, 1]));
        self::assertNull($validate(['x', null]));
        self::assertNull($validate([1 => false]));
        self::assertNull($validate(['name' => 'x']));
    }

    public function test_missing_and_true_items_leave_tails_untouched(): void {
        $implicit = self::validator('validateTuplesResponse201Body');
        $explicit = self::validator('validateTuplesResponse202Body');
        self::assertSame([7, 'tail', null], $implicit([7, 'tail', null]));
        self::assertSame([true, ['tail']], $explicit([true, ['tail']]));
        self::assertNull($implicit(['7', 'tail']));
        self::assertNull($explicit([1, 'tail']));
    }

    public function test_tail_constraints_and_item_counts_apply_to_json_lists(): void {
        $validate = self::validator('validateTuplesResponse200Body');
        self::assertSame(['x', true], $validate(['x', true]));
        self::assertSame(['x', true, 1, 2], $validate(['x', true, 1, 2]));
        self::assertNull($validate(['x']));
        self::assertNull($validate(['x', true, 0]));
        self::assertNull($validate(['x', true, '1']));
        self::assertNull($validate(['x', true, 1, 2, 3]));
    }

    public function test_parameter_coercion_keeps_lists_and_respects_tail_boundaries(): void {
        $validate = self::validator('validateTuplesQueryParameters');
        self::assertSame(
            ['tuple' => ['7', true, 2]],
            $validate(['tuple' => [7, 'true', '2']]),
        );

        self::assertSame(['tuple' => null], $validate(['tuple' => null]));
        self::assertNull($validate(['tuple' => ['7', 'false', '0']]));
        self::assertNull($validate(['tuple' => ['7']]));
        self::assertNull($validate(['tuple' => [1 => 'false', 0 => '7']]));
        self::assertNull($validate(['tuple' => new \ArrayIterator([
            '7',
            'false',
        ])]));
    }

    public function test_tuple_assert_returns_the_validated_list_without_coercion(): void {
        $tuple = new OpenApiTupleType([Type\int()], null);
        $short = Result::from(static fn() => $tuple->assert([]));
        $invalid = Result::from(static fn() => $tuple->assert(['1']));
        $surplus = Result::from(static fn() => $tuple->assert([1, 2]));
        self::assertTrue($short->ok);
        self::assertSame([], $short->data);
        self::assertFalse($invalid->ok);
        self::assertFalse($surplus->ok);
    }

    public function test_generated_tuple_types_preserve_phpdoc_refs_and_child_warnings(): void {
        $generated = Fixture::generate('tuples.yaml', self::FIXTURE_NAMESPACE);
        self::assertTrue($generated->ok);
        $output = $generated->data;
        $schemas = '/components/schemas';
        self::assertSame(
            [
                [
                    'code' => 'UNCHECKED_KEYWORD',
                    'pointer' => "{$schemas}/Closed/prefixItems/0/format",
                    'keyword' => 'format',
                ],
                [
                    'code' => 'UNCHECKED_KEYWORD',
                    'pointer' => "{$schemas}/Constrained/items/format",
                    'keyword' => 'format',
                ],
            ],
            $output['warnings'],
        );

        self::assertStringContainsString(
            '@psalm-type Closed = list<string|Flag>',
            $output['source'],
        );

        self::assertStringContainsString(
            '@psalm-type Constrained = list<string|Flag|positive-int>|null',
            $output['source'],
        );

        self::assertStringContainsString(
            '@return list<mixed>|null',
            $output['source'],
        );
    }

    private static function validator(string $method): Closure {
        $namespace = self::FIXTURE_NAMESPACE;
        $validator = ["{$namespace}\\Endpoints", $method];
        if (!is_callable($validator)) {
            self::fail("No generated validator {$method}");
        }

        return Closure::fromCallable($validator);
    }
}
