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
