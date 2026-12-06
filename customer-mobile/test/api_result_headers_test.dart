import 'package:flutter_test/flutter_test.dart';
import 'package:customer_mobile/core/network/interfaces/api_result.dart';

void main() {
  test('successful API result retains opaque response headers when mapped', () {
    const etag = '"v7-01J00000000000000000000000"';
    final result = ApiResult.success('customer', headers: {'etag': etag});

    expect(result.headers['etag'], etag);
    expect(result.map((value) => value.length).headers['etag'], etag);
  });
}
