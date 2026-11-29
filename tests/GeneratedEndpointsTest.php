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

    public function test_length_limits_are_checked_after_parameter_coercion(): void {
        $accepted = Endpoints::validateGetPetRequestHeaders([
            'X-Request-ID' => 123,
        ]);

        self::assertSame(['X-Request-ID' => '123'], $accepted);
        self::assertNull(Endpoints::validateGetPetRequestHeaders([
            'X-Request-ID' => 1234,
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

    public function test_any_of_allows_a_value_matching_two_branches(): void {
        self::assertSame(1, Endpoints::validateComposeSchemaResponse200Body(1));
        self::assertSame(
            1.5,
            Endpoints::validateComposeSchemaResponse200Body(1.5),
        );

        self::assertNull(Endpoints::validateComposeSchemaResponse200Body('1'));
    }

    public function test_one_of_requires_exactly_one_branch_to_match(): void {
        self::assertNull(Endpoints::validateComposeSchemaRequestBody(1));
        self::assertSame(1.5, Endpoints::validateComposeSchemaRequestBody(1.5));
        self::assertSame(
            'Rex',
            Endpoints::validateComposeSchemaRequestBody('Rex'),
        );

        self::assertNull(Endpoints::validateComposeSchemaRequestBody([]));
    }

    public function test_all_of_checks_refs_and_nested_branch_constraints(): void {
        $body = ['name' => 'Rex', 'id' => 7, 'selection' => 'a'];
        self::assertSame(
            $body,
            Endpoints::validateComposeSchemaResponse201Body($body),
        );

        self::assertNull(Endpoints::validateComposeSchemaResponse201Body([
            'name' => 'Rex',
            'selection' => 'a',
        ]));

        self::assertNull(Endpoints::validateComposeSchemaResponse201Body([
            'id' => 7,
            'selection' => 'a',
        ]));

        self::assertNull(Endpoints::validateComposeSchemaResponse201Body([
            ...$body,
            'selection' => false,
        ]));
    }

    public function test_all_of_cannot_add_fields_to_a_closed_branch(): void {
        self::assertNull(Endpoints::validateComposeSchemaResponse202Body([
            'id' => 7,
            'name' => 'Rex',
        ]));

        self::assertNull(Endpoints::validateComposeSchemaResponse202Body([
            'id' => 7,
        ]));
    }

    public function test_parent_type_also_applies_to_composition(): void {
        self::assertSame(1, Endpoints::validateComposeSchemaResponse203Body(1));
        self::assertNull(Endpoints::validateComposeSchemaResponse203Body(1.5));
        self::assertNull(Endpoints::validateComposeSchemaResponse203Body('1'));
    }

    public function test_string_bounds_count_unicode_code_points(): void {
        $body = ['code' => 'é猫🙂', 'count' => 5];
        self::assertSame(
            $body,
            Endpoints::validateGetConstrainedResponse200Body($body),
        );

        $max = [...$body, 'code' => '🙂🙂🙂🙂🙂🙂🙂🙂'];
        self::assertSame(
            $max,
            Endpoints::validateGetConstrainedResponse200Body($max),
        );

        self::assertNull(Endpoints::validateGetConstrainedResponse200Body([
            ...$body,
            'code' => 'é猫',
        ]));

        self::assertNull(Endpoints::validateGetConstrainedResponse200Body([
            ...$body,
            'code' => '123456789',
        ]));

        self::assertNull(Endpoints::validateGetConstrainedResponse200Body([
            ...$body,
            'code' => 123,
        ]));
    }

    public function test_list_bounds_and_item_bounds_apply_to_nullable_lists(): void {
        $body = ['code' => 'ABC', 'count' => 5];
        foreach ([null, ['猫'], ['猫', 'a']] as $codes) {
            $input = $body;
            $input['codes'] = $codes;
            self::assertSame(
                $input,
                Endpoints::validateGetConstrainedResponse200Body($input),
            );
        }

        foreach ([[], ['x', 'y', 'z'], ['xy']] as $codes) {
            $input = $body;
            $input['codes'] = $codes;
            self::assertNull(Endpoints::validateGetConstrainedResponse200Body(
                $input,
            ));
        }
    }

    public function test_length_limits_also_apply_to_typed_enums(): void {
        $body = ['code' => 'ABC', 'count' => 5, 'mode' => 'quick'];
        self::assertSame(
            $body,
            Endpoints::validateGetConstrainedResponse200Body($body),
        );

        self::assertNull(Endpoints::validateGetConstrainedResponse200Body([
            ...$body,
            'mode' => 'thorough',
        ]));
    }

    public function test_integer_bounds_include_the_endpoints_without_coercing_bodies(): void {
        foreach ([5, 10] as $count) {
            $input = ['code' => 'ABC', 'count' => $count];
            self::assertSame(
                $input,
                Endpoints::validateGetConstrainedResponse200Body($input),
            );
        }

        foreach ([4, 11, '5', 5.0] as $count) {
            $input = ['code' => 'ABC', 'count' => $count];
            self::assertNull(Endpoints::validateGetConstrainedResponse200Body(
                $input,
            ));
        }
    }

    public function test_number_bounds_combine_inclusive_and_exclusive_limits(): void {
        foreach ([0.75, 1, 2.25, null] as $ratio) {
            $input = ['code' => 'ABC', 'count' => 5, 'ratio' => $ratio];
            self::assertSame(
                $input,
                Endpoints::validateGetConstrainedResponse200Body($input),
            );
        }

        foreach ([0.5, 2.5, '1', INF, NAN] as $ratio) {
            $input = ['code' => 'ABC', 'count' => 5, 'ratio' => $ratio];
            self::assertNull(Endpoints::validateGetConstrainedResponse200Body(
                $input,
            ));
        }
    }

    public function test_numeric_limits_are_checked_after_parameter_coercion(): void {
        $query = Endpoints::validateGetPetQueryParameters(['limit' => '10']);
        self::assertSame(['limit' => 10], $query);
        self::assertNull(Endpoints::validateGetPetQueryParameters([
            'limit' => '11',
        ]));
    }

    public function test_multiple_of_checks_integers_and_exact_decimals(): void {
        $body = ['code' => 'ABC', 'count' => 5];
        self::assertNull(Endpoints::validateGetConstrainedResponse200Body([
            ...$body,
            'count' => 6,
        ]));

        foreach ([0, -0.3, 0.3, 1, null] as $step) {
            $input = $body;
            $input['step'] = $step;
            self::assertSame(
                $input,
                Endpoints::validateGetConstrainedResponse200Body($input),
            );
        }

        foreach ([0.300_000_000_000_000_04, 0.31, '0.3', INF] as $step) {
            $input = $body;
            $input['step'] = $step;
            self::assertNull(Endpoints::validateGetConstrainedResponse200Body(
                $input,
            ));
        }
    }

    public function test_multiple_of_is_checked_after_parameter_coercion(): void {
        $accepted = Endpoints::validateGetPetQueryParameters([
            'limit' => '4',
            'step' => '0.3',
        ]);

        self::assertSame(['limit' => 4, 'step' => 0.3], $accepted);
        self::assertNull(Endpoints::validateGetPetQueryParameters([
            'limit' => '5',
        ]));

        self::assertNull(Endpoints::validateGetPetQueryParameters([
            'step' => '0.30000000000000004',
        ]));
    }

    public function test_unchecked_constraints_are_not_enforced(): void {
        $body = ['code' => 'abc', 'count' => 5];
        self::assertSame(
            $body,
            Endpoints::validateGetConstrainedResponse200Body($body),
        );
    }
}
