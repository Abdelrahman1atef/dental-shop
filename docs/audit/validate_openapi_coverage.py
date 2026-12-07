"""Check progressive OpenAPI coverage against the approved S02 registry."""

import re
from urllib.parse import unquote


HTTP_METHODS = {"get", "put", "post", "delete", "options", "head", "patch", "trace"}
PATH_METADATA = {"summary", "description", "servers", "parameters"}


def require(condition, message):
    if not condition:
        raise ValueError(message)


def unique_keys(entries):
    result = {}
    for key, value in entries:
        require(key not in result, f"Duplicate JSON key: {key}")
        result[key] = value
    return result


def resolve(document, reference):
    require(isinstance(reference, str) and reference.startswith("#/"),
            f"Use a bundled local schema or contract reference: {reference}")
    value = document
    for part in unquote(reference[2:]).split("/"):
        key = part.replace("~1", "/").replace("~0", "~")
        require(isinstance(value, dict) and key in value, f"Unresolved reference: {reference}")
        value = value[key]
    return value


def validate_references(document, node):
    if isinstance(node, dict):
        if "$ref" in node:
            resolve(document, node["$ref"])
        for value in node.values():
            validate_references(document, value)
    elif isinstance(node, list):
        for value in node:
            validate_references(document, value)


def contract_object(document, value):
    seen = set()
    while "$ref" in value:
        ref = value["$ref"]
        require(ref not in seen, f"Circular contract reference: {ref}")
        seen.add(ref)
        value = resolve(document, ref)
    return value


IDENTITY_CONTRACTS = {
    "F01-API-005": ("Customer", ["CustomerWebSession", "CustomerMobileBearer"]),
    "F14-API-003": ("AdminSession", ["AdminWebSession"]),
}
IDENTITY_ERRORS = {
    "400": "BAD_REQUEST", "401": "UNAUTHENTICATED", "403": "FORBIDDEN",
    "429": "RATE_LIMIT_EXCEEDED", "500": "INTERNAL_ERROR", "503": "SERVICE_UNAVAILABLE",
}
# S02 identity DTOs, S03-G01/G05 and existing operation release gates.
IDENTITY_GATES = {
    "F01-API-005": {"DEP-022", "S02-V02", "S02-V03", "S03-G03", "S03-G04",
                    "S03-G05", "S04-G03"},
    "F14-API-003": {"DEP-018", "S02-V03", "S03-G03", "S04-G01", "S04-G03"},
}
STRONG_ETAG = r'^"v[1-9][0-9]*-[^\x00-\x20"\x7f]+"(?![\s\S])'
# Decimal prefixes at or below the unsigned BIGINT maximum.
ADMIN_ID_PATTERN = (
    r'^(?:[1-9][0-9]{0,18}|'
    r'18446744073709551615|'
    r'1[0-7][0-9]{18}|'
    r'18[0-3][0-9]{17}|'
    r'184[0-3][0-9]{16}|'
    r'1844[0-5][0-9]{15}|'
    r'18446[0-6][0-9]{14}|'
    r'184467[0-3][0-9]{13}|'
    r'1844674[0-3][0-9]{12}|'
    r'184467440[0-6][0-9]{10}|'
    r'1844674407[0-2][0-9]{9}|'
    r'18446744073[0-6][0-9]{8}|'
    r'1844674407370[0-8][0-9]{6}|'
    r'18446744073709[0-4][0-9]{5}|'
    r'184467440737095[0-4][0-9]{4}|'
    r'1844674407370955[0-0][0-9]{3}|'
    r'18446744073709551[0-5][0-9]{2}|'
    r'184467440737095516[0-0][0-9]{1}|'
    r'1844674407370955161[0-4])(?![\s\S])'
)
IDENTITY_STATUS = {"type": "string", "enum": ["active", "disabled"]}
IDENTITY_VERSION = {"type": "integer", "minimum": 1, "maximum": 4294967295}
IDENTITY_PROPERTIES = {
    "Customer": {
        "id": {"type": "string", "minLength": 26, "maxLength": 26},
        "mobile": {"type": "string", "minLength": 1, "maxLength": 20,
                   "pattern": r"^\+201[0125][0-9]{8}$"},
        "email": {"type": "string", "minLength": 1, "maxLength": 254, "format": "email"},
        "display_name": {"type": ["string", "null"], "minLength": 1, "maxLength": 150},
        "locale": {"type": ["string", "null"], "enum": ["ar", "en", None]},
        "status": IDENTITY_STATUS,
        "version": IDENTITY_VERSION,
    },
    "AdminUser": {
        "id": {"type": "string", "pattern": ADMIN_ID_PATTERN},
        "username": {"type": "string", "minLength": 1, "maxLength": 120},
        "display_name": {"type": "string", "minLength": 1, "maxLength": 150},
        "status": IDENTITY_STATUS,
        "version": IDENTITY_VERSION,
        "role_codes": {"type": "array", "items": {"type": "string"}},
    },
    "AdminSession": {
        "user": {"$ref": "#/components/schemas/AdminUser"},
        "mfa_required": {"type": "boolean"},
        "mfa_verified": {"type": "boolean"},
        "stage": {"type": "string", "enum": ["active", "enrollment_required", "mfa_required", "recovery_enrollment"]},
        'session_context': {'type': 'string', 'pattern': '^[0-9a-f]{64}$'},
        'expires_at': {'type': 'string', 'format': 'date-time'},
        'mfa_expires_at': {'type': ['string', 'null'], 'format': 'date-time'},
        'fresh_mfa_expires_at': {'type': ['string', 'null'], 'format': 'date-time'},
        "owner_security_access": {"$ref": "#/components/schemas/OwnerSecurityAccess"},
        "catalog_draft_access": {"$ref": "#/components/schemas/CatalogDraftAccess"},
    },
}


def validate_identity(document, operation_id, path_item, operation):
    dto, channels = IDENTITY_CONTRACTS[operation_id]
    require(IDENTITY_GATES[operation_id] <= set(operation.get("x-release-gates", [])),
            f"{operation_id}: missing identity release gates")
    security = operation.get("security", [])
    expected = [{name: []} for name in channels]
    require(len(security) == len(expected) and all(item in security for item in expected),
            f"{operation_id}: incorrect identity security alternatives")
    schemes = document["components"]["securitySchemes"]
    cookies = []
    for name in ("CustomerWebSession", "AdminWebSession"):
        scheme = contract_object(document, schemes[name])
        expected_cookie = ("__Host-dental-customer" if name == "CustomerWebSession" else
                           re.fullmatch(r"__draft_[a-z_]+_cookie__", scheme.get("name", "")))
        require(scheme.get("type") == "apiKey" and scheme.get("in") == "cookie"
                and (scheme.get("name") == expected_cookie if isinstance(expected_cookie, str)
                     else expected_cookie is not None),
                f"{operation_id}: invalid symbolic cookie scheme")
        cookies.append(scheme["name"])
    require(cookies[0] != cookies[1], f"{operation_id}: shared cookie scheme")
    bearer = contract_object(document, schemes["CustomerMobileBearer"])
    require(bearer.get("type") == "http" and bearer.get("scheme") == "bearer",
            f"{operation_id}: invalid customer bearer scheme")
    require(not path_item.get("parameters") and not operation.get("parameters"),
            f"{operation_id}: identity reads have no request selectors")

    responses = operation.get("responses", {})
    require(set(responses) == {"200", *IDENTITY_ERRORS}, f"{operation_id}: incorrect response statuses")
    for status, entry in responses.items():
        response = contract_object(document, entry)
        headers = {key.lower(): contract_object(document, value)
                   for key, value in response.get("headers", {}).items()}
        require(len(headers) == len(response.get("headers", {})),
                f"{operation_id}: duplicate {status} headers")
        expected_headers = {"x-request-id": {"required": True, "schema": {"type": "string", "format": "uuid"}}}
        if status == "429":
            expected_headers["retry-after"] = {"required": True, "schema": {"type": "string"}}
        if status == "401" and dto == "Customer":
            expected_headers["www-authenticate"] = {"schema": {"type": "string", "pattern": "^Bearer(?: |$)"}}
        if status == "200" and dto == "Customer":
            expected_headers["etag"] = {
                "required": True,
                "schema": {"type": "string", "pattern": STRONG_ETAG},
            }
        actual_headers = {key: {k: v for k, v in value.items() if k != "description"}
                          for key, value in headers.items()}
        require(actual_headers == expected_headers, f"{operation_id}: incorrect {status} headers")
        schema = response.get("content", {}).get("application/json", {}).get("schema")
        if status == "200":
            require(schema == {
                "type": "object", "required": ["status", "message", "data"],
                "properties": {"status": {"const": True}, "message": {"type": "string"},
                               "data": {"$ref": f"#/components/schemas/{dto}"}},
                "additionalProperties": False,
            }, f"{operation_id}: incorrect success envelope or DTO")
        else:
            require(schema == {"$ref": "#/components/schemas/ApiError",
                               "properties": {"code": {"const": IDENTITY_ERRORS[status]}}},
                    f"{operation_id}: incorrect {status} error contract")

    schemas = document["components"]["schemas"]
    for name, expected in IDENTITY_PROPERTIES.items():
        schema = schemas[name]
        properties = schema.get("properties", {})
        require(schema.get("type") == "object" and schema.get("additionalProperties") is False
                and sorted(schema.get("required", [])) == sorted(expected)
                and set(properties) == set(expected),
                f"{operation_id}: incorrect {name} projection")
        for field, contract in expected.items():
            shape = {key: value for key, value in properties[field].items() if key != "description"}
            require(shape == contract, f"{operation_id}: incorrect {name}.{field} contract")
    error = schemas["ApiError"]
    require(error.get("type") == "object" and error.get("additionalProperties") is False
            and set(error.get("required", [])) == {"status", "message", "code", "data"}
            and error.get("properties") == {
                "status": {"const": False}, "message": {"type": "string"},
                "code": {"type": "string"}, "data": {"type": "null"},
                "errors": {"type": "object", "additionalProperties": {
                    "type": "array", "items": {"type": "string"},
                }},
            }, f"{operation_id}: incorrect canonical error envelope")


def validate_controls(document, record, path_item, operation):
    operation_id = record["operationId"]
    audience, raw_flags = record["flags"].split("; ", 1)
    flags = set(raw_flags.split(","))
    gates = operation.get("x-release-gates", [])
    require(isinstance(gates, list) and all(isinstance(gate, str) and gate.strip() for gate in gates),
            f"{operation_id}: invalid release gates")
    require("G" not in flags or gates, f"{operation_id}: missing source gate metadata")

    security = operation.get("security", document.get("security", []))
    if audience in {"A", "F", "C", "W"}:
        require(security and all(security), f"{operation_id}: anonymous security alternative")
        schemes = document.get("components", {}).get("securitySchemes", {})
        for alternative in security:
            for key in alternative:
                require(key in schemes, f"{operation_id}: unknown security scheme {key}")
            if audience in {"A", "F"}:
                require(any(
                    contract_object(document, schemes[key]).get("in") == "cookie"
                    for key in alternative
                ), f"{operation_id}: admin access requires a cookie scheme")
                require(all(
                    contract_object(document, schemes[key]).get("scheme", "").lower() != "bearer"
                    for key in alternative
                ), f"{operation_id}: admin access cannot use bearer credentials")

    if operation_id.startswith("F14-") and operation_id != "F14-API-003":
        require({"DEP-018", "S03-G03", "S04-G03"} <= set(gates),
                f"{operation_id}: missing admin authentication gates")
        transport = operation_id in {"F14-API-001", "F14-API-028", "F14-API-031"}
        require(operation.get("security") == [{"AdminTransport" if transport else "AdminWebSession": []}],
                f"{operation_id}: incorrect admin credential channel")
        if record["method"] != "GET":
            require(any(entry.get("in") == "header" and entry.get("name") == "X-Admin-CSRF"
                        and entry.get("required") is True for entry in operation.get("parameters", [])),
                    f"{operation_id}: missing admin CSRF binding")

    if operation_id in IDENTITY_CONTRACTS:
        validate_identity(document, operation_id, path_item, operation)

    parameters = {}
    for entry in (*path_item.get("parameters", []), *operation.get("parameters", [])):
        parameter = contract_object(document, entry)
        name = parameter["name"].lower() if parameter["in"] == "header" else parameter["name"]
        parameters[(parameter["in"], name)] = parameter
    for name in re.findall(r"\{([^{}]+)\}", record["path"]):
        require(parameters.get(("path", name), {}).get("required") is True,
                f"{operation_id}: missing required path parameter {name}")
    for flag, header in (("I", "idempotency-key"), ("V", "if-match")):
        required = parameters.get(("header", header), {}).get("required") is True
        require(required == (flag in flags), f"{operation_id}: incorrect {header} requirement")
    if record["method"] == "GET":
        require("requestBody" not in operation, f"{operation_id}: GET request body")

    responses = operation.get("responses", {})
    if "I" in flags:
        require("409" in responses, f"{operation_id}: missing idempotency conflict response")
    if "V" in flags:
        require({"412", "428"} <= responses.keys(), f"{operation_id}: missing precondition responses")
    successes = {
        status: contract_object(document, response)
        for status, response in responses.items()
        if re.fullmatch(r"2\d\d", status)
    }
    expected_status = re.search(r"— (2\d\d)", record["response"])
    require(successes and (not expected_status or expected_status[1] in successes),
            f"{operation_id}: missing approved success response")
    for status, response in successes.items():
        require(status == "204" or response.get("content"), f"{operation_id}: missing response content")
        require(status != "204" or (expected_status and expected_status[1] == "204"),
                f"{operation_id}: 204 is reserved for expressly approved operations")
        if "application/json" in response.get("content", {}) and audience != "W":
            require("x-request-id" in {name.lower() for name in response.get("headers", {})},
                    f"{operation_id}: missing correlation response header")
        for media_type, content in response.get("content", {}).items():
            require("schema" in content, f"{operation_id}: missing {media_type} response schema")
        if "L" in flags:
            schema = contract_object(document, response.get("content", {}).get("application/json", {}).get("schema", {}))
            require({"data", "pagination"} <= set(schema.get("required", [])),
                    f"{operation_id}: missing required pagination")
            require(schema.get("properties", {}).get("pagination", {}).get("$ref") ==
                    "#/components/schemas/Pagination", f"{operation_id}: use the canonical Pagination schema")
    if "L" in flags:
        for name, minimum, maximum, default in (("page", 1, None, 1), ("per_page", 1, 100, 20)):
            schema = contract_object(document, parameters.get(("query", name), {}).get("schema", {}))
            require(schema.get("type") == "integer" and schema.get("minimum") == minimum
                    and schema.get("default") == default
                    and (maximum is None or schema.get("maximum") == maximum),
                    f"{operation_id}: invalid {name} pagination input")


def validate_coverage(document, records):
    """Count authored operations separately from release gates and missing contracts."""
    require(document.get("openapi", "").startswith("3.1."), "Expected OpenAPI 3.1")
    require(document.get("servers") == [{"url": "/api/v1"}], "Expected the canonical API v1 prefix")
    registry = {record["operationId"]: record for record in records}
    pairs = {(record["method"], record["path"]) for record in records}
    require(len(registry) == len(pairs) == len(records), "Duplicate canonical registry entry")
    validate_references(document, document)
    defined = {}
    for path, path_item in document["paths"].items():
        for method, value in path_item.items():
            if method in PATH_METADATA or method.startswith("x-"):
                continue
            require(method in HTTP_METHODS, f"{path}: unsupported path item key {method}")
            operation_id = value.get("operationId")
            require(operation_id in registry, f"{method.upper()} {path}: unknown operation ID {operation_id}")
            require(operation_id not in defined, f"Duplicate OpenAPI operation ID {operation_id}")
            record = registry[operation_id]
            require((record["method"], record["path"]) == (method.upper(), path),
                    f"{operation_id}: method/path differs from S02")
            validate_controls(document, record, path_item, value)
            defined[operation_id] = value.get("x-release-gates", [])
    missing = registry.keys() - defined.keys()
    gated_missing = {operation_id for operation_id in missing
                     if "G" in registry[operation_id]["flags"].split("; ", 1)[1].split(",")}
    return defined, missing, gated_missing
