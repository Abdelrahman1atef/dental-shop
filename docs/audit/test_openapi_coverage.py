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
        self.assertIn("F01-API-001", defined)
        self.assertEqual(len(defined), 97)
        self.assertEqual({"F07-API-001", "F07-API-002", "F07-API-003", "F07-API-004"} & set(defined),
                         {"F07-API-001", "F07-API-002", "F07-API-003", "F07-API-004"})
        self.assertTrue({
            "F02-API-018", "F02-API-020", "F02-API-021",
            "F14-API-022", "F14-API-023", "F14-API-024",
        } <= set(defined))
        self.assertTrue({"F07-API-006", "F07-API-007", "F07-API-008", "F07-API-009",
                         "F14-API-034", "F14-API-035", "F14-API-036"} <= set(defined))
        self.assertTrue({"F07-API-010", "F07-API-011", "F07-API-012", "F07-API-013",
                         "F07-API-014", "F07-API-015", "F07-API-016", "F07-API-017",
                         "F14-API-016", "F14-API-017"} <= set(defined))
        self.assertTrue({"F06-API-001", "F06-API-002", "F06-API-004", "F06-API-005",
                         "F06-API-006", "F06-API-007", "F06-API-008", "F06-API-023"} <= set(defined))
        self.assertTrue("F06-API-003" in defined)
        # F06-API-009 stays out: lifting a held lot is a policy question the owner has not answered,
        # not a path this draft is missing.
        self.assertFalse("F06-API-009" in defined)
        # The twelve identifiers the payment sequence owed index rows and paths for.
        self.assertTrue({
            "F03-API-009", "F04-API-020", "F04-API-021", "F04-API-022", "F04-API-023",
            "F14-API-037", "F14-API-038", "F14-API-039", "F14-API-040",
            "F14-API-041", "F14-API-042", "F02-API-031", "F02-API-032",
        } <= set(defined))
        self.assertEqual(len(self.records), 311)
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
        customer = dict(id="0" * 26, mobile="+201000000000", email="fixture@example.test",
                        display_name=None, locale=None, status="active", version=1)
        admin = dict(id="18446744073709551615", username="fixture", display_name="Fixture",
                     status="active", version=1, role_codes=[])
        for path, payload, changes in (
            ("/me", customer, (dict(id=1), dict(id="short"), dict(mobile="010"),
                              dict(locale="fr"), dict(email=None), dict(email="bad"), dict(version=0),
                              dict(version=2 ** 32), dict(password_hash="fixture"))),
            ("/admin/me", dict(user=admin, mfa_required=True, mfa_verified=False, stage="mfa_required",
                              session_context="a" * 64, expires_at="2099-01-01T00:00:00Z",
                              mfa_expires_at=None, fresh_mfa_expires_at=None,
                              owner_security_access=dict(staff_onboarding=False, staff_recovery=False,
                                                         staff_security_management=False),
                              catalog_draft_access=dict(read_operations=[], write_operations=[])),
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
            ("Customer", "email", {"type": ["string", "null"]}),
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

    def test_approved_admin_additions_preserve_requests_responses_and_headers(self):
        token = "A" * 43
        date = "2026-12-06T12:00:00Z"
        operations = (
            (25, "post", "/admin/auth/mfa/enrollment/start", {},
             dict(provisioning_uri="otpauth://totp/fixture", expires_at=date), True, False, False),
            (26, "post", "/admin/users/{id}/activation-code", {},
             dict(activation_code=token, expires_at=date), True, True, True),
            (27, "delete", "/admin/users/{id}/activation-code", {},
             dict(revoked=True), False, True, False),
            (28, "post", "/admin/auth/activate",
             dict(username="fixture", activation_code=token, password="long synthetic phrase"),
             dict(activated=True), False, False, False),
            (29, "post", "/admin/users/{id}/recovery-authorizations", dict(reason_code="PHONE_AND_CODE_LOST"),
             dict(recovery_code=token, expires_at=date), True, True, True),
            (30, "delete", "/admin/users/{id}/recovery-authorizations/current", {},
             dict(revoked=True), False, True, False),
            (31, "post", "/admin/auth/recovery", dict(username="fixture", password="long synthetic phrase",
             method="owner_emergency", code=token), dict(stage="recovery_enrollment", expires_at=date),
             False, False, False),
            (32, "post", "/admin/auth/recovery-codes/rotate", dict(current_password="long synthetic phrase"),
             dict(recovery_code=None, emergency_code=None), True, False, True),
            (33, "post", "/admin/auth/password/change",
             dict(current_password="long synthetic phrase", new_password="another synthetic phrase"),
             dict(changed=True), False, False, False),
        )
        from validate_openapi_coverage import contract_object
        for number, method, path, payload, data, secret, versioned, idem in operations:
            with self.subTest(number=number):
                operation = self.draft["paths"][path][method]
                self.assertEqual(operation["operationId"], f"F14-API-{number:03}")
                self.assertEqual(operation["security"], [
                    {"AdminTransport" if number in (28, 31) else "AdminWebSession": []}
                ])
                headers = {p["name"] for p in operation["parameters"] if p["in"] == "header" and p["required"]}
                self.assertIn("X-Admin-CSRF", headers)
                self.assertEqual("If-Match" in headers, versioned)
                self.assertEqual("Idempotency-Key" in headers, idem)
                receipt = next((p for p in operation["parameters"] if p["name"] == "X-Idempotency-Recovery"), None)
                self.assertEqual(receipt is not None, idem)
                if receipt is not None:
                    self.assertEqual(receipt["schema"], {"const": "1"})
                    self.assertFalse(receipt["required"])
                    self.assertIn("404", operation["responses"])
                if payload:
                    request = operation["requestBody"]["content"]["application/json"]["schema"]
                    validator = Draft202012Validator(request, format_checker=FormatChecker())
                    self.assertTrue(validator.is_valid(payload))
                    self.assertFalse(validator.is_valid(payload | dict(extra=True)))
                    incomplete = dict(payload)
                    incomplete.pop(next(iter(incomplete)))
                    self.assertFalse(validator.is_valid(incomplete))
                result = operation["responses"]["200"]
                self.assertIn("X-Request-ID", result["headers"])
                self.assertEqual("Cache-Control" in result["headers"], secret)
                self.assertEqual("ETag" in result["headers"], versioned)
                schema = result["content"]["application/json"]["schema"]
                validator = Draft202012Validator(schema, format_checker=FormatChecker())
                envelope = dict(status=True, message="", data=data)
                self.assertTrue(validator.is_valid(envelope))
                self.assertFalse(validator.is_valid(envelope | dict(data=data | dict(password_hash="fixture"))))
                unauthorized = contract_object(self.draft, operation["responses"]["401"])
                unauthorized_schema = unauthorized["content"]["application/json"]["schema"]
                self.assertEqual(unauthorized_schema["properties"]["code"], {"const": "UNAUTHENTICATED"})
                throttled = contract_object(self.draft, operation["responses"]["429"])
                self.assertTrue(throttled["headers"]["Retry-After"]["required"])

    def test_admin_mutations_reject_crossed_credentials_and_missing_csrf_header(self):
        path = "/admin/auth/recovery"
        draft = deepcopy(self.draft)
        draft["paths"][path]["post"]["security"] = [{"CustomerWebSession": []}]
        with self.assertRaisesRegex(ValueError, "incorrect admin credential channel"):
            validate_coverage(draft, self.records)
        draft = deepcopy(self.draft)
        draft["paths"][path]["post"]["parameters"] = []
        with self.assertRaisesRegex(ValueError, "missing admin CSRF binding"):
            validate_coverage(draft, self.records)

    def test_identity_selector_is_rejected(self):
        self.draft["paths"]["/me"]["parameters"] = [
            {"name": "customer_id", "in": "query", "schema": {"type": "string"}}
        ]
        with self.assertRaisesRegex(ValueError, "no request selectors"):
            validate_coverage(self.draft, self.records)


if __name__ == "__main__":
    unittest.main()
