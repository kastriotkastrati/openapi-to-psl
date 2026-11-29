<?php declare(strict_types=1);

namespace OpenApiToPsl\Tests;

use OpenApiToPsl\Diagnostics;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class RecursiveEndpointsTest extends TestCase
{
    private const string NAMESPACE = 'OpenApiToPsl\\Tests\\RecursiveRuntime';

    #[\Override]
    public static function setUpBeforeClass(): void {
        $generated = Fixture::generate(
            'guarded-recursion.yaml',
            self::NAMESPACE,
        );

        self::assertSame([], Diagnostics::errorsOf([$generated]));
        self::assertTrue($generated->ok);
        self::assertSame([], $generated->data['warnings']);
        $source = $generated->data['source'];
        self::assertStringContainsString(
            'new OpenApiDeferredType(self::componentNodeSchema(...))',
            $source,
        );

        self::assertStringContainsString(
            "@psalm-type Node = array{'id': int, 'child'?: array<array-key, mixed>}",
            $source,
        );

        self::assertStringContainsString(
            '@psalm-type Branches = list<list<mixed>>',
            $source,
        );

        self::assertStringNotContainsString(
            'function componentPrunedSchema(',
            $source,
        );

        $file = tmpfile();
        self::assertIsResource($file);
        $written = fwrite($file, $source);
        self::assertSame(strlen($source), $written);
        $path = stream_get_meta_data($file)['uri'];
        require $path;
        fclose($file);
    }

    public function test_validates_the_entire_recursive_object(): void {
        $method = 'validateGetNodeResponse200Body';
        $valid = ['id' => 1, 'child' => ['id' => 2, 'child' => ['id' => 3]]];
        $invalid = [
            'id' => 1,
            'child' => ['id' => 2, 'child' => ['id' => '3']],
        ];

        self::assertSame($valid, self::validate($method, $valid));
        self::assertNull(self::validate($method, $invalid));
    }

    public function test_validates_recursive_array_elements_and_their_limits(): void {
        $method = 'validateGetBranchesResponse200Body';
        $valid = [[], [[[]]]];
        self::assertSame($valid, self::validate($method, $valid));
        self::assertNull(self::validate($method, [[['not a list']]]));
        self::assertNull(self::validate($method, [[[[], [], []]]]));
    }

    public function test_validates_recursive_tuple_positions_and_tail(): void {
        $method = 'validateGetTupleResponse200Body';
        $valid = [[], 'root', [[], 'child']];
        self::assertSame($valid, self::validate($method, $valid));
        self::assertNull(self::validate($method, ['not a tuple', 'root']));
        self::assertNull(self::validate($method, [[], 'root', [[], 42]]));
    }

    public function test_validates_recursive_dictionary_values(): void {
        $method = 'validateGetDictionaryResponse200Body';
        $valid = ['root' => ['branch' => ['leaf' => []]]];
        self::assertSame($valid, self::validate($method, $valid));
        self::assertNull(self::validate($method, [
            'root' => ['branch' => ['leaf' => false]],
        ]));
    }

    public function test_validates_mutual_recursion_through_a_same_input_reference(): void {
        $method = 'validateGetMutualResponse200Body';
        $valid = [
            'right' => [
                'label' => 'outer',
                'left' => ['right' => ['label' => 'inner']],
            ],
        ];

        $invalid = [
            'right' => [
                'label' => 'outer',
                'left' => ['right' => ['label' => 1]],
            ],
        ];

        self::assertSame($valid, self::validate($method, $valid));
        self::assertNull(self::validate($method, $invalid));
    }

    public function test_coerces_recursive_query_children_and_rejects_cyclic_arrays(): void {
        $method = 'validateGetQueryQueryParameters';
        $value = ['node' => ['id' => '1', 'child' => ['id' => '2']]];
        $expected = ['node' => ['id' => 1, 'child' => ['id' => 2]]];
        $cyclic = ['id' => 1];
        $cyclic['child'] = &$cyclic;
        self::assertSame($expected, self::validate($method, $value));
        self::assertNull(self::validate($method, ['node' => $cyclic]));
        self::assertNull(self::validate(
            'validateGetNodeResponse200Body',
            $cyclic,
        ));

        self::assertSame($expected, self::validate($method, $value));
    }

    private static function validate(string $method, mixed $value): mixed {
        $class = self::NAMESPACE . '\\Endpoints';
        self::assertTrue(class_exists($class, false));
        $validator = new ReflectionMethod($class, $method);
        return $validator->invoke(null, $value);
    }
}
