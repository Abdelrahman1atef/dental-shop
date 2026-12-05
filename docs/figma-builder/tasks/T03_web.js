// ===== T03: all 16 Customer Web screens, grouped by category =====
// Content is placeholder: names, prices, numbers and dates are samples. Anything not decided is TBD.
async function T03_web() {
  await initH();
  await loadKit();
  const CATS = ['Consumables', 'Restorative materials', 'Instruments', 'Equipment'];
  const S = (id, name, blocks, extra) => Object.assign({ id, name, blocks }, extra || {});
  const groups = [
    ['1.1 Discover and browse', [
      S('W01', 'Home', [['h', 'Dental supplies for your clinic'], ['pills', ['All'].concat(CATS), 0], ['tiles', PRODUCTS, 4]]),
      S('W02', 'Catalog', [['h', 'Catalog'], ['pills', ['All'].concat(CATS), 1], ['links', ['Category', 'Pack size', 'Shade', 'Sort by'], -1, 'primary'], ['tiles', PRODUCTS, 4]]),
      S('W03', 'Product detail', [
        ['links', ['Restorative materials'], -1],
        ['split', 560, 528,
          [['photo', 560, 560]],
          [['h', 'Composite syringe, 4 g'], ['note', 'SKU 4892-A2'], ['h2', 'EGP 420.00'],
           ['tabs', 'Shade', ['A1', 'A2', 'A3', 'B1'], 1], ['tabs', 'Pack', ['1 syringe', '5 syringes'], 0], ['p', 'In stock'], ['buy']]],
        ['rows', null, [['Expiry', 'Shown per lot'], ['Storage', 'TBD'], ['Who can buy this', 'TBD, set after legal review']]]
      ])
    ]],
    ['1.2 Cart and checkout', [
      S('W04', 'Cart', [
        ['h', 'Cart'],
        ['notice', 'Price changed since you added Composite syringe A2. Was EGP 420.00, now EGP 450.00.', 'Accept new price'],
        ['rows', 'Items', [['Composite syringe A2, 4 g x 2', 'EGP 900.00'], ['Nitrile gloves, medium x 1', 'EGP 285.00'], ['Cotton rolls no. 2 x 1', 'Out of stock, remove to continue']]],
        ['rows', 'Total', [['Subtotal', 'EGP 1,185.00'], ['Delivery and fees', 'TBD']]],
        ['btn', 'Continue to checkout', 'Primary', 280]
      ]),
      S('W10', 'Checkout', [
        ['rows', 'Your order', [['Composite syringe A2, 4 g x 2', 'EGP 840.00'], ['Nitrile gloves, medium x 1', 'EGP 285.00'], ['Bonding agent, 5 ml x 1', 'EGP 650.00'], ['Total', 'EGP 1,775.00']]],
        ['fields', 'Delivery for this order', [['Recipient name', 'Full name'], ['Mobile number', '01XXXXXXXXX'], ['Address', 'Street, building, floor'], ['Area', 'Select an area']]],
        ['h2', 'Payment'],
        ['radio', [['Cash on delivery', 1], ['Pay online', 0, 'Not available yet']]],
        ['btn', 'Confirm order'], ['note', 'You can cancel within 30 minutes.']
      ], { narrow: true, min: true }),
      S('W11', 'Order received', [
        ['h', 'Order received'],
        ['rows', null, [['Order number', 'DS-000123'], ['Status', 'Received'], ['Payment', 'Cash on delivery'], ['Total', 'EGP 1,775.00']]],
        ['p', 'We process orders during working hours. Hours: TBD.'],
        ['btn', 'View order']
      ], { narrow: true })
    ]],
    ['1.3 Account and access', [
      S('W05', 'Create account', [
        ['h', 'Create account'], ['p', 'You need an account to place an order.'],
        ['fields', null, [['Full name', 'Your name'], ['Mobile number', 'Egyptian mobile, 01XXXXXXXXX'], ['Email (optional)', 'name@example.com'], ['Password', 'At least 8 characters']]],
        ['checks', [['I agree to the Terms and Privacy policy', 1], ['Send me offers and news (optional)', 0]]],
        ['btn', 'Create account'], ['links', ['Already have an account? Sign in'], -1, 'primary']
      ], { narrow: true }),
      S('W06', 'Sign in', [
        ['h', 'Sign in'], ['note', 'Sign in to continue to checkout.'],
        ['fields', null, [['Mobile number', '01XXXXXXXXX'], ['Password', 'Password']]],
        ['btn', 'Sign in'], ['links', ['Forgot access', 'Create account'], -1, 'primary']
      ], { narrow: true }),
      S('W07', 'Recover access', [
        ['h', 'Recover access'], ['p', 'Enter your mobile number. We will show the steps that are available for your account.'],
        ['fields', null, [['Mobile number', '01XXXXXXXXX']]], ['btn', 'Continue'],
        ['note', 'If you cannot recover access, contact support. Contact channels: TBD.']
      ], { narrow: true }),
      S('W08', 'Account', [
        ['h', 'Account'], ['links', ['Profile', 'Eligibility', 'Orders', 'Cases', 'Help'], 0],
        ['rows', 'Your details', [['Name', 'Dr. Sample Name'], ['Mobile number', '01XXXXXXXXX'], ['Email', 'Not set'], ['Language', 'English'], ['Eligibility', 'Pending review']]],
        ['checks', [['Order updates by SMS or call (needed for delivery)', 1], ['Offers and news (optional)', 0]]],
        ['note', 'Changing your mobile number needs a security check.'],
        ['btns', [['Edit details', 'Secondary']]]
      ], { narrow: true }),
      S('W09', 'Eligibility', [
        ['h', 'Eligibility to buy restricted items'],
        ['rows', null, [['Status', 'Pending review'], ['Submitted', 'TBD']]],
        ['p', 'Documents required: TBD, set after legal review.'],
        ['btn', 'Upload documents'],
        ['note', 'Some items cannot be bought until your eligibility is approved.']
      ], { narrow: true })
    ]],
    ['1.4 Orders and tracking', [
      S('W12', 'Orders', [
        ['h', 'Orders'],
        ['table', ['Order', 'Date', 'Status', 'Payment', 'Total', ''], [
          ['DS-000123', '12 Nov 2026', 'Received', 'Cash on delivery', 'EGP 1,775.00', '>Reorder'],
          ['DS-000118', '03 Nov 2026', 'Delivered', 'Cash on delivery', 'EGP 640.00', '>Reorder'],
          ['DS-000104', '21 Oct 2026', 'Cancelled', 'Cash on delivery', 'EGP 285.00', '>Reorder']]],
        ['note', 'Reorder fills a new cart with current prices and stock. It does not place an order.']
      ]),
      S('W13', 'Order detail', [
        ['h', 'Order DS-000123'],
        ['rows', 'Status', [['Order', 'Received'], ['Delivery', 'Not shipped'], ['Payment', 'Cash on delivery, due on delivery']]],
        ['rows', 'Items', [['Composite syringe A2, 4 g x 2', 'EGP 840.00'], ['Nitrile gloves, medium x 1', 'EGP 285.00'], ['Bonding agent, 5 ml x 1', 'EGP 650.00'], ['Total', 'EGP 1,775.00']]],
        ['links', ['Cancel order, 28 minutes left', 'Request a change', 'Return or complaint', 'Reorder'], -1, 'primary'],
        ['note', 'You can cancel for 30 minutes after confirming. Changes are possible until the carrier collects the order.']
      ])
    ]],
    ['1.5 Returns and support', [
      S('W14', 'Return or complaint', [
        ['h', 'Return, complaint or change'],
        ['fields', null, [['Order', 'Select an order'], ['Item and quantity', 'Select an item'], ['Reason', 'Select a reason'], ['What do you want?', 'Select an outcome'], ['Photos (optional)', 'Add photos'], ['Contact details', 'Mobile number']]],
        ['note', 'This sends a request for review. It is not an instant decision.'],
        ['btn', 'Send request']
      ], { narrow: true }),
      S('W15', 'Case status', [
        ['h', 'Case C-0045'],
        ['rows', null, [['Type', 'Return'], ['Order', 'DS-000123'], ['Status', 'Under review']]],
        ['rows', 'Steps', [['Request received', 'Done'], ['Item received', 'Waiting'], ['Quality check', 'Waiting'], ['Refund approved', 'Waiting'], ['Refund paid', 'Waiting']]],
        ['note', 'Refund approved and refund paid are separate steps. Time limits: TBD.']
      ]),
      S('W16', 'Help and policies', [
        ['h', 'Help'],
        ['rows', 'Contact', [['Phone', 'TBD'], ['WhatsApp', 'TBD'], ['Working hours', 'TBD']]],
        ['rows', 'Policies', [['Terms', 'Placeholder, pending legal review'], ['Privacy', 'Placeholder, pending legal review'], ['Delivery', 'Placeholder, pending legal review'], ['Returns', 'Placeholder, pending legal review'], ['Cancellation', 'Placeholder, pending legal review']]]
      ])
    ]]
  ];
  const out = await layoutGroups('03 Customer Web', 'Customer Web', groups, buildWebScreen);
  return 'Customer Web built: ' + out.length + ' screens (' + out.join(', ') + ')';
}
