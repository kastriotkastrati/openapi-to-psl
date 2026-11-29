<?php declare(strict_types=1);

namespace OpenApiToPsl\Tests;

use OpenApiToPsl\Tests\Fixtures\Endpoints;
use PHPUnit\Framework\TestCase;

final class GeneratedEndpointsTest extends TestCase
{
    public function test_request_and_response_validate_different_shapes(): void {
        $body = Endpoints::validateCreatePetRequestBody(['name' => 'Rex']);
        $payload = ['id' => 7, 'name' => 'Rex', 'status' => 'available'];
        $response = Endpoints::validateCreatePetResponse201Body($payload);
        self::assertSame(['name' => 'Rex'], $body);
        self::assertSame($payload, $response);
        self::assertNull(Endpoints::validateCreatePetRequestBody($payload));
        self::assertNull(Endpoints::validateCreatePetResponse201Body($body));
    }

    public function test_path_query_and_headers_have_separate_validators(): void {
        $path = Endpoints::validateGetPetPathParameters(['id' => '7']);
        $query = Endpoints::validateGetPetQueryParameters(['limit' => '2']);
        $headers = Endpoints::validateGetPetRequestHeaders([
            'X-Request-ID' => 'abc',
        ]);

        self::assertSame(['id' => 7], $path);
        self::assertSame(['limit' => 2], $query);
        self::assertSame(['X-Request-ID' => 'abc'], $headers);
        self::assertSame([], Endpoints::validateGetPetQueryParameters([]));
        self::assertNull(Endpoints::validateGetPetPathParameters([]));
        self::assertNull(Endpoints::validateGetPetPathParameters([
            'id' => 'x',
        ]));

        self::assertNull(Endpoints::validateGetPetQueryParameters([
            'limit' => 0,
        ]));
    }

    public function test_components_and_empty_responses_are_not_public(): void {
        $methods = get_class_methods(Endpoints::class);
        self::assertContains('validateGetPetResponse200Body', $methods);
        self::assertNotContains('pet', $methods);
        self::assertNotContains('componentPetSchema', $methods);
        self::assertNotContains('getPetResponse200BodyValidator', $methods);
        self::assertNotContains('validateCreateOwnerResponse204Body', $methods);
    }

    public function test_open_objects_keep_unknown_fields_and_number_types(): void {
        $pet = [
            'id' => 7,
            'name' => 'Rex',
            'status' => 'sold',
            'weight' => 1,
            'nickname' => null,
            'extra' => ['kept' => true],
        ];

        $heavy = [
            'id' => 8,
            'name' => 'Max',
            'status' => 'pending',
            'weight' => 41.5,
        ];

        self::assertSame($pet, Endpoints::validateGetPetResponse200Body($pet));
        self::assertSame(
            $heavy,
            Endpoints::validateGetPetResponse200Body($heavy),
        );
    }

    public function test_invalid_json_bodies_return_null_without_coercion(): void {
        $valid = ['id' => 7, 'name' => 'Rex', 'status' => 'sold'];
        self::assertNull(Endpoints::validateGetPetResponse200Body([
            ...$valid,
            'id' => 0,
        ]));

        self::assertNull(Endpoints::validateGetPetResponse200Body([
            ...$valid,
            'name' => '',
        ]));

        self::assertNull(Endpoints::validateGetPetResponse200Body([
            ...$valid,
            'status' => 'lost',
        ]));

        self::assertNull(Endpoints::validateGetPetResponse200Body([
            'id' => 7,
            'status' => 'sold',
        ]));

        self::assertNull(Endpoints::validateGetPetResponse200Body([
            ...$valid,
            'weight' => '1.5',
        ]));

        self::assertNull(Endpoints::validateGetPetResponse200Body([
            ...$valid,
            'birthYear' => 2020.0,
        ]));

        self::assertNull(Endpoints::validateGetPetResponse200Body('Rex'));
    }

    public function test_closed_objects_reject_unknown_fields(): void {
        $owner = [
            'pets' => [['id' => 1, 'name' => 'Rex', 'status' => 'available']],
            'age' => 0,
            'address' => ['city' => 'Oslo', 'zip' => '0150'],
        ];

        self::assertSame(
            $owner,
            Endpoints::validateCreateOwnerRequestBody($owner),
        );

        self::assertNull(Endpoints::validateCreateOwnerRequestBody([
            ...$owner,
            'unknown' => 1,
        ]));

        self::assertNull(Endpoints::validateCreateOwnerRequestBody([
            ...$owner,
            'age' => -1,
        ]));

        self::assertNull(Endpoints::validateCreateOwnerRequestBody([
            ...$owner,
            'pets' => [['id' => 1, 'status' => 'sold']],
        ]));
    }

    public function test_maps_accept_integer_keys_from_json(): void {
        $json = '{"1": "one", "b": "bee"}';
        $labels = Endpoints::validateGetLabelsResponse200Body(json_decode(
            $json,
            associative: true,
        ));

        self::assertSame([1 => 'one', 'b' => 'bee'], $labels);
        self::assertNull(Endpoints::validateGetLabelsResponse200Body([
            'a' => 1,
        ]));
    }

    public function test_special_character_keys_round_trip(): void {
        $json = '{"1": 5, "": true, "with space": "x", "a/b~c": "e", "{$x}\"": "y"}';
        $result = Endpoints::validateGetOddPropertiesResponse200Body(json_decode(
            $json,
            associative: true,
        ));

        self::assertSame(
            [
                1 => 5,
                '' => true,
                'with space' => 'x',
                'a/b~c' => 'e',
                '{$x}"' => 'y',
            ],
            $result,
        );
    }

    public function test_enums_keep_falsy_success_values_and_reject_nonmembers(): void {
        self::assertSame(2, Endpoints::validateGetPriorityResponse200Body(2));
        self::assertNull(Endpoints::validateGetPriorityResponse200Body(4));
        self::assertTrue(Endpoints::validateGetAvailabilityResponse200Body(
            true,
        ));

        self::assertNull(Endpoints::validateGetAvailabilityResponse200Body(
            false,
        ));

        self::assertSame(['a', 1, 2.5, false, null], [
            Endpoints::validateGetScalarResponse200Body('a'),
            Endpoints::validateGetScalarResponse200Body(1),
            Endpoints::validateGetScalarResponse200Body(2.5),
            Endpoints::validateGetScalarResponse200Body(false),
            Endpoints::validateGetScalarResponse200Body(null),
        ]);

        self::assertNull(Endpoints::validateGetScalarResponse200Body('b'));
        self::assertNull(Endpoints::validateGetScalarResponse200Body(true));
        self::assertNull(Endpoints::validateGetScalarResponse200Body(1.0));
        self::assertNull(Endpoints::validateGetToggleResponse200Body(null));
        self::assertSame(
            'on',
            Endpoints::validateGetToggleResponse200Body('on'),
        );

        self::assertNull(Endpoints::validateGetToggleResponse200Body('maybe'));
    }

    public function test_references_and_nullable_lists_check_their_targets(): void {
        $pets = [['id' => 1, 'name' => 'Rex', 'status' => 'sold']];
        self::assertSame(
            $pets,
            Endpoints::validateListPetsResponse200Body($pets),
        );

        self::assertNull(Endpoints::validateListPetsResponse200Body([[
            'id' => -1,
            'name' => 'Rex',
            'status' => 'sold',
        ]]));

        self::assertNull(Endpoints::validateGetNullableListResponse200Body(
            null,
        ));

        self::assertSame(
            [1, 2],
            Endpoints::validateGetNullableListResponse200Body([1, 2]),
        );

        self::assertNull(Endpoints::validateGetNullableListResponse200Body([
            0,
        ]));
    }

    public function test_unchecked_constraints_are_not_enforced(): void {
        $body = ['code' => 'x', 'count' => 3, 'ratio' => -1];
        self::assertSame(
            $body,
            Endpoints::validateGetConstrainedResponse200Body($body),
        );
    }
}
