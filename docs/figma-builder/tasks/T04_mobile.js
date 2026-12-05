// ===== T04: all 16 Customer Mobile screens, grouped by category =====
// Placeholder content: names, prices, numbers and dates are samples. Anything not decided is TBD.
async function T04_mobile() {
  await initH();
  await loadKit();
  const S = (id, name, extra) => Object.assign({ id, name }, extra);
  const MOBILE_TILES = [PRODUCTS[0], PRODUCTS[1], PRODUCTS[2], PRODUCTS[3], PRODUCTS[4], PRODUCTS[7]];
  const groups = [
    ['2.1 Discover and browse', [
      S('M01', 'Home', { title: 'Dental Shop', search: true, nav: 0, blocks: [
        ['pills', ['All', 'Consumables', 'Restorative', 'Instruments', 'Equipment'], 0], ['tiles', MOBILE_TILES, 2]] }),
      S('M02', 'Catalog', { title: 'Catalog', search: true, nav: 1, blocks: [
        ['links', ['Category', 'Pack', 'Shade', 'Sort'], -1, 'primary'], ['tiles', MOBILE_TILES, 2]] }),
      S('M03', 'Product detail', { title: 'Product', back: true, bar: 'Add to cart', blocks: [
        ['photo', 358, 300], ['h', 'Composite syringe, 4 g'], ['note', 'SKU 4892-A2'], ['h2', 'EGP 420.00'],
        ['tabs', 'Shade', ['A1', 'A2', 'A3', 'B1'], 1], ['tabs', 'Pack', ['1 syringe', '5 syringes'], 0], ['p', 'In stock'],
        ['rows', null, [['Expiry', 'Shown per lot'], ['Storage', 'TBD'], ['Who can buy this', 'TBD']]]] })
    ]],
    ['2.2 Cart and checkout', [
      S('M04', 'Cart', { title: 'Cart', back: true, bar: 'Continue to checkout', blocks: [
        ['notice', 'Price changed since you added Composite syringe A2. Was EGP 420.00, now EGP 450.00.', 'Accept'],
        ['rows', 'Items', [['Composite syringe A2 x 2', 'EGP 900.00'], ['Nitrile gloves x 1', 'EGP 285.00'], ['Cotton rolls no. 2 x 1', 'Out of stock']]],
        ['rows', 'Total', [['Subtotal', 'EGP 1,185.00'], ['Delivery and fees', 'TBD']]]] }),
      S('M10', 'Checkout', { title: 'Checkout', back: true, bar: 'Confirm order', barNote: 'You can cancel within 30 minutes.', blocks: [
        ['rows', 'Your order', [['Composite syringe A2 x 2', 'EGP 840.00'], ['Nitrile gloves x 1', 'EGP 285.00'], ['Bonding agent x 1', 'EGP 650.00'], ['Total', 'EGP 1,775.00']]],
        ['fields', 'Delivery for this order', [['Recipient name', 'Full name'], ['Mobile number', '01XXXXXXXXX'], ['Address', 'Street, building, floor'], ['Area', 'Select an area']]],
        ['h2', 'Payment'], ['radio', [['Cash on delivery', 1], ['Pay online', 0, 'Not available yet']]]] }),
      S('M11', 'Order received', { title: 'Order received', blocks: [
        ['rows', null, [['Order number', 'DS-000123'], ['Status', 'Received'], ['Payment', 'Cash on delivery'], ['Total', 'EGP 1,775.00']]],
        ['p', 'We process orders during working hours. Hours: TBD.'], ['btn', 'View orders']] })
    ]],
    ['2.3 Account and access', [
      S('M05', 'Create account', { title: 'Create account', back: true, blocks: [
        ['p', 'You need an account to place an order.'],
        ['fields', null, [['Full name', 'Your name'], ['Mobile number', 'Egyptian mobile, 01XXXXXXXXX'], ['Email (optional)', 'name@example.com'], ['Password', 'At least 8 characters']]],
        ['checks', [['I agree to the Terms and Privacy policy', 1], ['Send me offers and news (optional)', 0]]],
        ['btn', 'Create account']] }),
      S('M06', 'Sign in', { title: 'Sign in', back: true, blocks: [
        ['note', 'Sign in to continue to checkout.'],
        ['fields', null, [['Mobile number', '01XXXXXXXXX'], ['Password', 'Password']]],
        ['btn', 'Sign in'], ['links', ['Forgot access', 'Create account'], -1, 'primary']] }),
      S('M07', 'Recover access', { title: 'Recover access', back: true, blocks: [
        ['p', 'Enter your mobile number. We will show the steps that are available for your account.'],
        ['fields', null, [['Mobile number', '01XXXXXXXXX']]], ['btn', 'Continue'],
        ['note', 'If you cannot recover access, contact support. Contact channels: TBD.']] }),
      S('M08', 'Account', { title: 'Account', nav: 4, blocks: [
        ['rows', 'Your details', [['Name', 'Dr. Sample Name'], ['Mobile number', '01XXXXXXXXX'], ['Email', 'Not set'], ['Language', 'English'], ['Eligibility', 'Pending review']]],
        ['checks', [['Order updates by SMS or call (needed for delivery)', 1], ['Push notifications for order status (optional)', 0], ['Offers and news (optional)', 0]]],
        ['note', 'Notifications are optional. Your order page is always the source of truth.']] }),
      S('M09', 'Eligibility', { title: 'Eligibility', back: true, blocks: [
        ['rows', null, [['Status', 'Pending review'], ['Submitted', 'TBD']]],
        ['p', 'Documents required: TBD, set after legal review.'], ['btn', 'Upload documents'],
        ['note', 'Some items cannot be bought until your eligibility is approved.']] })
    ]],
    ['2.4 Orders and tracking', [
      S('M12', 'Orders', { title: 'Orders', nav: 3, blocks: [
        ['rows', null, [['DS-000123, 12 Nov', 'Received'], ['DS-000118, 03 Nov', 'Delivered'], ['DS-000104, 21 Oct', 'Cancelled']]],
        ['vlinks', ['Reorder DS-000123', 'Reorder DS-000118']],
        ['note', 'Reorder fills a new cart with current prices and stock. It does not place an order.']] }),
      S('M13', 'Order detail', { title: 'Order DS-000123', back: true, blocks: [
        ['rows', 'Status', [['Order', 'Received'], ['Delivery', 'Not shipped'], ['Payment', 'Cash on delivery']]],
        ['rows', 'Items', [['Composite syringe A2 x 2', 'EGP 840.00'], ['Nitrile gloves x 1', 'EGP 285.00'], ['Bonding agent x 1', 'EGP 650.00'], ['Total', 'EGP 1,775.00']]],
        ['vlinks', ['Cancel order, 28 minutes left', 'Request a change', 'Return or complaint']],
        ['note', 'You can cancel for 30 minutes after confirming. Changes are possible until the carrier collects the order.']] })
    ]],
    ['2.5 Returns and support', [
      S('M14', 'Return or complaint', { title: 'Return or complaint', back: true, bar: 'Send request', blocks: [
        ['fields', null, [['Order', 'Select an order'], ['Item and quantity', 'Select an item'], ['Reason', 'Select a reason'], ['What do you want?', 'Select an outcome'], ['Photos (optional)', 'Add photos']]],
        ['note', 'This sends a request for review. It is not an instant decision.']] }),
      S('M15', 'Case status', { title: 'Case C-0045', back: true, blocks: [
        ['rows', null, [['Type', 'Return'], ['Order', 'DS-000123'], ['Status', 'Under review']]],
        ['rows', 'Steps', [['Request received', 'Done'], ['Item received', 'Waiting'], ['Quality check', 'Waiting'], ['Refund approved', 'Waiting'], ['Refund paid', 'Waiting']]],
        ['note', 'Refund approved and refund paid are separate steps. Time limits: TBD.']] }),
      S('M16', 'Help and policies', { title: 'Help', nav: 4, blocks: [
        ['rows', 'Contact', [['Phone', 'TBD'], ['WhatsApp', 'TBD'], ['Working hours', 'TBD']]],
        ['rows', 'Policies', [['Terms', 'Pending legal review'], ['Privacy', 'Pending legal review'], ['Delivery', 'Pending legal review'], ['Returns', 'Pending legal review'], ['Cancellation', 'Pending legal review']]],
        ['note', 'Notification settings are in Account.']] })
    ]]
  ];
  const out = await layoutGroups('04 Customer Mobile', 'Customer Mobile', groups, buildMobileScreen);
  return 'Customer Mobile built: ' + out.length + ' screens (' + out.join(', ') + ')';
}
