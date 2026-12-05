"""Regression fixtures for pagination and incremental registry coverage."""

import json
from pathlib import Path
import unittest

from jsonschema import Draft202012Validator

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


if __name__ == "__main__":
    unittest.main()
