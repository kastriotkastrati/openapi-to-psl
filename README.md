# openapi-to-psl

Generates plain PHP [PSL](https://github.com/azjezz/psl) validators for a subset of OpenAPI 3.0/3.1. Operation IDs such as `repos/get` become PHP method names such as `validateReposGetResponse200Body()`. If an operation ID is omitted, the name comes from the HTTP method and path.

Declared JSON body schemas get validators (`application/json` and concrete `application/*+json` types). An `UNCHECKED_KEYWORD` warning means a constraint such as `pattern` is not enforced.

## Install with Composer

Requires PHP 8.5 and Composer. The package includes compiled PHP and runs without typedhp.

```sh
composer config repositories.openapi-to-psl vcs https://github.com/kastriotkastrati/openapi-to-psl
composer require --dev kastriotkastrati/openapi-to-psl
vendor/bin/openapi-to-psl <spec> <namespace> <output-file>
```

## Run from a checkout

```sh
composer install --no-dev
bin/openapi-to-psl <spec> <namespace> <output-file>
```

## Example

`openapi.yaml`:

```yaml
openapi: 3.1.0
info: { title: Pets, version: 1.0.0 }
paths:
  /pets:
    post:
      operationId: createPet
      requestBody:
        content:
          application/json:
            schema: { type: object, required: [name], properties: { name: { type: string } } }
      responses:
        '201':
          description: Created
          content:
            application/json:
              schema: { type: object, required: [id], properties: { id: { type: integer } } }
```

Generate `Endpoints.php`:

```sh
vendor/bin/openapi-to-psl openapi.yaml Demo Endpoints.php
```

Pass decoded values to the validators. Parameter validators take decoded parameter maps. The HTTP layer handles serialization metadata such as `style` and `explode`. Generated files need `php-standard-library/type`, plus `php-standard-library/str` for string length and numeric constraints or `php-standard-library/vec` for tuples.

```php
<?php

require 'vendor/autoload.php';
require 'Endpoints.php';

$body = Demo\Endpoints::validateCreatePetRequestBody(['name' => 'Milo']);
$created = Demo\Endpoints::validateCreatePetResponse201Body(['id' => 1]);
```

Invalid data returns `null`, not an exception. A valid JSON `null` also returns `null` if the schema allows it.

Typed strings support `minLength` and `maxLength`; typed arrays support `minItems` and `maxItems`. Typed integers and numbers support `minimum`, `maximum`, `exclusiveMinimum`, `exclusiveMaximum`, and `multipleOf` in both OpenAPI versions. For `multipleOf`, floats use their shortest round-tripping decimal representation.

Local `$ref`s can target schemas, parameters, request bodies, and responses. Recursive schemas must descend into a field or item; their validators limit input nesting to 128 levels.

Object validators enforce a typed `additionalProperties` schema on extra fields. Composition supports `not`, including standalone negated patterns that PHP PCRE can evaluate. The generator reports unchecked keywords such as `discriminator` and ordinary `pattern`. Oversized decimal bounds on YAML integer schemas are applied over the native PHP integer range. This also accepts canonical quoted decimal bounds outside that range because the YAML parser exposes both forms as strings.

OpenAPI 3.1 supports boolean schemas, scalar `const`, and typed arrays with `prefixItems`. `anyOf`, `oneOf`, and `allOf` work with supported schemas. `allOf` checks every branch at runtime; its PHPDoc uses the first branch’s type.

## Development

`./scripts/build` regenerates `build/` using `typedhp`. The generator embeds helper code and PHPDoc from `src/Generation/PhpTemplate/` in the generated file.
