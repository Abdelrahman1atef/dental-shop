"""Regression fixtures for pagination and incremental registry coverage."""

from copy import deepcopy
import json
from pathlib import Path
import unittest

from jsonschema import Draft202012Validator, FormatChecker

from validate_openapi_coverage import unique_keys, validate_coverage


ARCHITECTURE = Path(__file__).resolve().parents[1] / "architecture"


class ContractTests(unittest.TestCase):
    def setUp(self):
        self.draft = json.loads((ARCHITECTURE / "openapi-draft.json").read_text(encoding="utf-8"))
        self.records = json.loads((ARCHITECTURE / "api-operation-index.json").read_text(
            encoding="utf-8"))["operations"]

    def test_pagination_bounds_and_canonical_name(self):
        validate = Draft202012Validator(self.draft["components"]["schemas"]["Pagination"])
        page = dict(current_page=1, per_page=100, total=0, last_page=1, has_more=False)
        self.assertTrue(validate.is_valid(page))
        legacy = dict(page, page=page["current_page"])
        del legacy["current_page"]
        self.assertFalse(validate.is_valid(legacy))
        for change in (dict(current_page=0), dict(per_page=0), dict(per_page=101),
                       dict(total=-1), dict(total=2 ** 53), dict(last_page=0),
                       dict(has_more="false")):
            with self.subTest(change=change):
                self.assertFalse(validate.is_valid(page | change))

    def test_draft_supports_partial_coverage_and_reports_release_gates(self):
        defined, missing, gated_missing = validate_coverage(self.draft, self.records)
        self.assertTrue(defined["F01-API-005"])
        self.assertTrue(defined["F14-API-003"])
        self.assertIn("F01-API-001", gated_missing)
        self.assertEqual(len(defined), 23)
        self.assertEqual(len(self.records), 283)
        self.assertEqual(len(defined) + len(missing), len(self.records))

    def test_invented_operation_and_alias_are_rejected(self):
        operation = self.draft["paths"].pop("/me")
        self.draft["paths"]["/alias"] = operation
        with self.assertRaisesRegex(ValueError, "method/path differs"):
            validate_coverage(self.draft, self.records)
        operation["get"]["operationId"] = "invented"
        with self.assertRaisesRegex(ValueError, "unknown operation ID"):
            validate_coverage(self.draft, self.records)

    def test_duplicate_json_key_is_rejected(self):
        with self.assertRaisesRegex(ValueError, "Duplicate JSON key"):
            json.loads('{"get": {}, "get": {}}', object_pairs_hook=unique_keys)

    def test_dangling_reference_is_rejected(self):
        self.draft["paths"]["/me"]["get"]["responses"]["401"]["$ref"] += "-missing"
        with self.assertRaisesRegex(ValueError, "Unresolved reference"):
            validate_coverage(self.draft, self.records)

    def test_admin_cannot_be_anonymous_or_bearer_authenticated(self):
        operation = self.draft["paths"]["/admin/me"]["get"]
        operation["security"] = [{}]
        with self.assertRaisesRegex(ValueError, "anonymous security alternative"):
            validate_coverage(self.draft, self.records)
        operation["security"] = [{"AdminWebSession": [], "CustomerMobileBearer": []}]
        with self.assertRaisesRegex(ValueError, "cannot use bearer"):
            validate_coverage(self.draft, self.records)

    def test_exact_identity_alternatives(self):
        for path, security in (
            ("/admin/me", [{"CustomerWebSession": []}]),
            ("/admin/me", [{"CustomerMobileBearer": []}]),
            ("/me", [{"AdminWebSession": []}]),
            ("/me", [{"CustomerWebSession": []}]),
            ("/me", [{"CustomerWebSession": [], "CustomerMobileBearer": []}]),
            ("/me", [{}, {"CustomerMobileBearer": []}]),
            ("/me", [{"Other": []}]),
        ):
            with self.subTest(path=path, security=security):
                operation = self.draft["paths"][path]["get"]
                original = operation["security"]
                operation["security"] = security
                with self.assertRaises(ValueError):
                    validate_coverage(self.draft, self.records)
                operation["security"] = original

    def test_wrong_transport_is_rejected(self):
        self.draft["components"]["securitySchemes"]["CustomerMobileBearer"]["scheme"] = "basic"
        with self.assertRaisesRegex(ValueError, "invalid customer bearer scheme"):
            validate_coverage(self.draft, self.records)

    def test_swapped_success_projection_is_rejected(self):
        response = self.draft["paths"]["/me"]["get"]["responses"]["200"]
        response["content"]["application/json"]["schema"]["properties"]["data"]["$ref"] = (
            "#/components/schemas/AdminSession"
        )
        with self.assertRaisesRegex(ValueError, "incorrect success envelope or DTO"):
            validate_coverage(self.draft, self.records)

    def test_sensitive_projection_is_rejected(self):
        self.draft["components"]["schemas"]["Customer"]["properties"]["password_hash"] = {}
        with self.assertRaisesRegex(ValueError, "incorrect Customer projection"):
            validate_coverage(self.draft, self.records)

    def test_identity_response_payload_constraints(self):
        customer = dict(id="0" * 26, mobile="+201000000000", email=None,
                        display_name=None, locale=None, status="active", version=1)
        admin = dict(id="18446744073709551615", username="fixture", display_name="Fixture",
                     status="active", version=1, role_codes=[])
        for path, payload, changes in (
            ("/me", customer, (dict(id=1), dict(id="short"), dict(mobile="010"),
                              dict(locale="fr"), dict(email="bad"), dict(version=0),
                              dict(version=2 ** 32), dict(password_hash="fixture"))),
            ("/admin/me", dict(user=admin, mfa_required=True, mfa_verified=False, stage="mfa_required",
                              owner_security_access=dict(staff_onboarding=False, staff_recovery=False,
                                                         staff_security_management=False)),
             (dict(user=admin | dict(id=1)), dict(user=admin | dict(id="18446744073709551616")),
              dict(user=admin | dict(id="1\n")), dict(mfa_verified=1), dict(token="fixture"))),
        ):
            schema = self.draft["paths"][path]["get"]["responses"]["200"]
            envelope = schema["content"]["application/json"]["schema"]
            validator = Draft202012Validator(
                {**envelope, "components": self.draft["components"]},
                format_checker=FormatChecker(),
            )
            fixture = dict(status=True, message="Fixture", data=payload)
            self.assertTrue(validator.is_valid(fixture), path)
            for change in changes:
                with self.subTest(path=path, change=change):
                    self.assertFalse(validator.is_valid(fixture | dict(data=payload | change)))

    def test_wrong_error_mapping_is_rejected(self):
        self.draft["paths"]["/me"]["get"]["responses"]["401"]["$ref"] = (
            "#/components/responses/Forbidden"
        )
        with self.assertRaises(ValueError):
            validate_coverage(self.draft, self.records)

    def test_missing_correlation_is_rejected(self):
        del self.draft["components"]["responses"]["Forbidden"]["headers"]["X-Request-ID"]
        with self.assertRaisesRegex(ValueError, "incorrect 403 headers"):
            validate_coverage(self.draft, self.records)

    def test_identity_headers_follow_operation_and_status(self):
        components = self.draft["components"]["responses"]
        paths = self.draft["paths"]
        for response, header in (
            (components["CustomerUnauthenticated"], "WWW-Authenticate"),
            (components["RateLimited"], "Retry-After"),
            (paths["/me"]["get"]["responses"]["200"], "ETag"),
        ):
            with self.subTest(header=header):
                removed = response["headers"].pop(header)
                with self.assertRaisesRegex(ValueError, "incorrect .* headers"):
                    validate_coverage(self.draft, self.records)
                response["headers"][header] = removed

    def test_identity_dto_schema_mutations_are_rejected(self):
        for name, field, change in (
            ("Customer", "email", {"type": "string"}),
            ("Customer", "email", {"format": "uri"}),
            ("Customer", "id", {"type": "integer"}),
            ("Customer", "id", {"maxLength": 27}),
            ("Customer", "locale", {"enum": ["ar", "en", "fr", None]}),
            ("Customer", "version", {"maximum": 2 ** 32}),
            ("Customer", "mobile", {"pattern": ".*"}),
            ("Customer", "display_name", {"maxLength": 151}),
            ("AdminUser", "id", {"pattern": "^[1-9][0-9]{0,19}$"}),
            ("AdminUser", "role_codes", {"items": {"type": "integer"}}),
            ("AdminUser", "status", {"enum": ["active"]}),
            ("AdminSession", "mfa_verified", {"type": ["boolean", "null"]}),
            ("AdminSession", "user", {"$ref": "#/components/schemas/Customer"}),
        ):
            with self.subTest(name=name, field=field, change=change):
                draft = deepcopy(self.draft)
                draft["components"]["schemas"][name]["properties"][field].update(change)
                with self.assertRaisesRegex(ValueError, rf"incorrect {name}\.{field} contract"):
                    validate_coverage(draft, self.records)

    def test_nullable_dto_key_is_still_required(self):
        self.draft["components"]["schemas"]["Customer"]["required"].remove("email")
        with self.assertRaisesRegex(ValueError, "incorrect Customer projection"):
            validate_coverage(self.draft, self.records)

    def test_customer_etag_requires_strong_representation_tag(self):
        schema = self.draft["paths"]["/me"]["get"]["responses"]["200"]["headers"]["ETag"]["schema"]
        validator = Draft202012Validator(schema)
        self.assertTrue(validator.is_valid('"v1-fixture"'))
        for invalid in ('"v1"', 'W/"v1-fixture"', '"v1-"', '*', '"v1-has space"', '"v1-fixture"\n'):
            with self.subTest(invalid=invalid):
                self.assertFalse(validator.is_valid(invalid))
        schema["pattern"] = r'^"v[1-9][0-9]*"$'
        with self.assertRaisesRegex(ValueError, "incorrect 200 headers"):
            validate_coverage(self.draft, self.records)

    def test_required_identity_release_gates_are_preserved(self):
        for path in ("/me", "/admin/me"):
            for gate in self.draft["paths"][path]["get"]["x-release-gates"]:
                with self.subTest(path=path, gate=gate):
                    draft = deepcopy(self.draft)
                    draft["paths"][path]["get"]["x-release-gates"].remove(gate)
                    with self.assertRaisesRegex(ValueError, "missing identity release gates"):
                        validate_coverage(draft, self.records)

    def test_identity_error_codes_are_operation_specific(self):
        for code in ("MFA_REQUIRED", "CSRF_FAILED", "UNAUTHENTICATED"):
            with self.subTest(code=code):
                draft = deepcopy(self.draft)
                schema = draft["components"]["responses"]["Forbidden"]["content"]["application/json"]["schema"]
                schema["properties"]["code"] = {"const": code}
                with self.assertRaisesRegex(ValueError, "incorrect 403 error contract"):
                    validate_coverage(draft, self.records)

    def test_identity_status_and_bearer_header_cannot_cross_operations(self):
        draft = deepcopy(self.draft)
        draft["paths"]["/admin/me"]["get"]["responses"]["401"]["$ref"] = (
            "#/components/responses/CustomerUnauthenticated"
        )
        with self.assertRaisesRegex(ValueError, "incorrect 401 headers"):
            validate_coverage(draft, self.records)
        responses = self.draft["paths"]["/me"]["get"]["responses"]
        responses["404"] = responses.pop("403")
        with self.assertRaisesRegex(ValueError, "incorrect response statuses"):
            validate_coverage(self.draft, self.records)

    def test_identity_selector_is_rejected(self):
        self.draft["paths"]["/me"]["parameters"] = [
            {"name": "customer_id", "in": "query", "schema": {"type": "string"}}
        ]
        with self.assertRaisesRegex(ValueError, "no request selectors"):
            validate_coverage(self.draft, self.records)


if __name__ == "__main__":
    unittest.main()
