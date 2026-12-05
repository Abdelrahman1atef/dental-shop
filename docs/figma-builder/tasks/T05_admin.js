// ===== T05: all 32 Super Admin screens, grouped by area =====
// Placeholder content: names, numbers and dates are samples. Anything not decided is TBD. Missing money is UNKNOWN, never zero.
async function T05_admin() {
  await initH();
  await loadKit();
  const S = (id, name, nav, blocks, extra) => Object.assign({ id, name, nav, blocks }, extra || {});
  const groups = [
    ['3.1 Access and overview', [
      S('A01', 'Sign in and two-step check', null, [
        ['h', 'Sign in'], ['fields', null, [['Email', 'name@example.com'], ['Password', 'Password']]], ['btn', 'Continue', 'Primary', 400],
        ['h2', 'Two-step verification'], ['fields', null, [['Code', '6-digit code']]], ['btn', 'Verify', 'Secondary', 400],
        ['note', 'Every sign-in attempt is logged. Owner and finance users must use two-step verification.']], { auth: true }),
      S('A02', 'Dashboard', 0, [['h', 'Today'],
        ['rows', 'To do today', [['Orders to confirm', '3'], ['Orders to pack', '5'], ['Deliveries to hand over', '2'], ['Stock alerts', 'UNKNOWN'], ['Cash differences open', 'UNKNOWN']]],
        ['rows', 'Waiting for your approval', [['Price change', 'Review'], ['Purchase order', 'Review'], ['Refund', 'Review']]]])
    ]],
    ['3.2 Catalog and pricing', [
      S('A03', 'SKU list', 1, [['h', 'SKUs'], ['btns', [['New SKU', 'Primary']]], ['tabsrow', ['All', 'Draft', 'In review', 'Published'], 0],
        ['table', ['SKU', 'Name', 'Category', 'Status', 'Stock'], [
          ['4892-A2', 'Composite syringe A2, 4 g', 'Restorative', 'Published', 'In stock'],
          ['5120-M', 'Nitrile gloves, medium', 'Consumables', 'Published', 'In stock'],
          ['6310-D', 'Diamond burs set, coarse', 'Instruments', 'Draft', 'No stock'],
          ['7005-C', 'Cotton rolls no. 2', 'Consumables', 'Published', '!Out of stock']]]]),
      S('A04', 'SKU editor', 1, [['h', 'Composite syringe, 4 g'], ['tabsrow', ['Details', 'Images and documents', 'Selling rules', 'Quality check', 'Approval'], 0],
        ['fields', null, [['Name', 'Composite syringe, 4 g'], ['Pack', '1 syringe'], ['Shade', 'A2'], ['Unit', 'Syringe']]],
        ['notice', 'This SKU cannot be published yet. Evidence and approval are missing.'],
        ['btns', [['Send for review', 'Primary'], ['Save draft', 'Secondary']]],
        ['note', 'Draft, then review, then owner approval. Nothing publishes automatically.']]),
      S('A05', 'Prices and approvals', 1, [['h', 'Prices'],
        ['table', ['SKU', 'Current price', 'Proposed', 'Landed cost', 'Status'], [
          ['4892-A2', 'EGP 420.00', 'EGP 450.00', 'EGP 360.00', 'Waiting for owner'],
          ['5120-M', 'EGP 285.00', 'EGP 285.00', 'UNKNOWN', 'No change'],
          ['6310-D', 'EGP 340.00', 'EGP 300.00', 'EGP 320.00', '!Below cost, blocked']]],
        ['btns', [['Approve selected', 'Primary'], ['Reject', 'Secondary']]],
        ['note', 'Staff can propose prices. Only the owner can publish them. Prices below cost are blocked.']]),
      S('A06', 'Campaigns', 1, [['h', 'Campaigns'], ['btns', [['New campaign', 'Primary']]],
        ['table', ['Campaign', 'Status', 'Items', 'Approval'], [['Campaign sample', 'Draft', '4 SKUs', 'Not requested'], ['Campaign sample 2', 'In review', '2 SKUs', 'Waiting for owner']]],
        ['note', 'Discount rules are TBD. A campaign cannot go live without owner approval.']]),
      S('A07', 'Bundles', 1, [['h', 'Bundles'], ['btns', [['New bundle', 'Primary']]],
        ['table', ['Bundle', 'Items', 'Price', 'Status'], [['Bundle sample', '3 SKUs', 'UNKNOWN', 'Draft']]],
        ['note', 'A bundle cannot be activated if a part is out of stock or has no price. Returning part of a bundle: TBD.']])
    ]],
    ['3.3 Inventory and QC', [
      S('A08', 'Inventory and lots', 2, [['h', 'Inventory'],
        ['table', ['SKU', 'Available', 'Reserved', 'Quarantine', 'Next expiry'], [['4892-A2', '12', '2', '0', '2027-03'], ['5120-M', '40', '5', '0', '2027-08'], ['7005-C', '0', '0', '0', 'Not applicable']]],
        ['note', 'Stock in quarantine or with a disputed count cannot be sold. Lots with the earliest expiry sell first.']]),
      S('A09', 'Goods receipt and quality check', 2, [['h', 'Receive goods'],
        ['fields', null, [['Purchase order', 'Select an approved PO'], ['Invoice or delivery note', 'Add document']]],
        ['table', ['SKU', 'Ordered', 'Received', 'Lot', 'Expiry'], [['4892-A2', '20', '20', 'Lot 2026-11A', '2027-03'], ['5120-M', '50', '45', 'Lot 5521', '2027-08']]],
        ['btns', [['Save receipt', 'Primary']]],
        ['note', 'Partial receipts are allowed. Stock is not released until the quality check passes.']]),
      S('A10', 'Stocktake', 2, [['h', 'Weekly stocktake'],
        ['table', ['SKU', 'Counted', 'On record', 'Difference', 'Status'], [['4892-A2', '12', '12', '0', 'Matches'], ['5120-M', '38', '40', '-2', '!Recount needed']]],
        ['btns', [['Submit count', 'Primary']]],
        ['note', 'A second person approves every adjustment. A disputed count cannot be sold.']]),
      S('A11', 'Stock and expiry alerts', 2, [['h', 'Stock and expiry alerts'],
        ['table', ['SKU', 'Alert', 'Detail', 'Status'], [['5120-M', 'Near expiry', 'Expiry threshold: TBD', 'Open'], ['7005-C', 'Low stock', 'Stock threshold: TBD', 'Acknowledged']]],
        ['note', 'No automatic purchasing. The owner sets the thresholds.']])
    ]],
    ['3.4 Purchasing', [
      S('A12', 'Distributors', 3, [['h', 'Distributors'], ['btns', [['Add distributor', 'Primary']]],
        ['table', ['Distributor', 'Contact', 'Documents', 'Verification'], [['Distributor sample', 'TBD', 'Terms on file', 'Verified'], ['Distributor sample 2', 'TBD', 'No documents', 'Not verified']]],
        ['note', 'Distributors are records for internal use. They do not get seller accounts.']]),
      S('A13', 'Compare offers', 3, [['h', 'Compare offers'],
        ['table', ['Distributor', 'Unit', 'Price', 'Date', 'Comparable'], [['Distributor sample', 'Syringe 4 g', 'EGP 340.00', '2026-11-10', 'Yes'], ['Distributor sample 2', 'Box of 5 syringes', 'EGP 1,600.00', '2026-11-12', '!No, different unit']]],
        ['note', 'Nothing is chosen automatically. Offers with different units or missing fields are marked as not comparable.']]),
      S('A14', 'Purchase orders', 3, [['h', 'Purchase orders'], ['btns', [['New purchase order', 'Primary']]], ['tabsrow', ['All', 'Draft', 'Owner approved', 'Sent', 'Partly received'], 0],
        ['table', ['PO', 'Distributor', 'Total', 'Status'], [['PO-0007', 'Distributor sample', 'EGP 8,000.00', 'Draft'], ['PO-0006', 'Distributor sample 2', 'EGP 3,200.00', 'Partly received']]],
        ['note', 'A purchase order cannot be sent before the owner approves it.']]),
      S('A15', 'Purchase order detail', 3, [['h', 'PO-0007'],
        ['rows', 'Order', [['Distributor', 'Distributor sample'], ['Status', 'Draft, waiting for owner'], ['Offer reference', 'Offer 2026-11-10']]],
        ['table', ['SKU', 'Quantity', 'Unit cost', 'Landed cost'], [['4892-A2', '20', 'EGP 340.00', 'UNKNOWN']]],
        ['notice', 'Landed cost is unknown. Add fees before sending for approval.'],
        ['btns', [['Send for owner approval', 'Primary'], ['Save draft', 'Secondary']]],
        ['note', 'Nothing is committed to a distributor without owner approval.']])
    ]],
    ['3.5 Orders and fulfillment', [
      S('A16', 'Orders', 4, [['h', 'Orders'], ['tabsrow', ['All', 'Needs review', 'To pack', 'Shipped'], 0],
        ['table', ['Order', 'Customer', 'Status', 'Payment', 'Total'], [['DS-000123', 'Dr. Sample', 'Received', 'Cash on delivery, not paid', 'EGP 1,775.00'], ['DS-000118', 'Dr. Sample 2', 'Delivered', 'Cash on delivery, with carrier', 'EGP 640.00']]],
        ['note', 'Delivery status and payment status are shown separately. Working hours: TBD.']]),
      S('A17', 'Order detail and change', 4, [['h', 'Order DS-000123'],
        ['rows', 'Order', [['Status', 'Received'], ['Reserved lots', 'Lot 2026-11A'], ['Support notes', 'None']]],
        ['h2', 'Request a change'],
        ['table', ['Item', 'Before', 'After', 'Difference'], [['Composite syringe A2 x 2', 'EGP 840.00', 'EGP 420.00', '-EGP 420.00']]],
        ['btns', [['Send change to customer', 'Primary'], ['Cancel', 'Secondary']]],
        ['note', 'Changes are possible until the carrier collects the order. The customer must agree before any change that affects them.']]),
      S('A18', 'Pick and pack', 4, [['h', 'Pick and pack'],
        ['table', ['SKU', 'Quantity', 'Lot', 'Checked'], [['4892-A2', '2', 'Lot 2026-11A', 'Yes'], ['5120-M', '1', 'Lot 5521', 'No']]],
        ['notice', 'One item is not checked. The order cannot ship in parts.'],
        ['btns', [['Mark as packed', 'Primary']]],
        ['note', 'All items must be checked before one shipment is handed to the carrier.']]),
      S('A19', 'Delivery and attempts', 4, [['h', 'Delivery'],
        ['rows', null, [['Carrier', 'TBD'], ['Shipment reference', 'TBD'], ['Attempt 1', 'Reason and date: TBD'], ['Attempt 2', 'Customer must be notified first']]],
        ['fields', null, [['Customer notice before attempt 2', 'Add proof'], ['Failure reason', 'Select a reason']]],
        ['btns', [['Save attempt', 'Primary'], ['Return to sender', 'Secondary']]],
        ['note', 'After two failed attempts the order returns to us. Notice channel: TBD.']]),
      S('A32', 'Customer cases', 4, [['h', 'Customer cases'],
        ['table', ['Case', 'Type', 'Order', 'Assigned to', 'Status'], [['C-0045', 'Return', 'DS-000123', 'Staff sample', 'Under review'], ['C-0046', 'Cancel after 30 minutes', 'DS-000118', 'Unassigned', 'Open']]],
        ['note', 'Service hours: TBD.']])
    ]],
    ['3.6 Returns and claims', [
      S('A20', 'Returns', 5, [['h', 'Returns'],
        ['table', ['Case', 'Order', 'Reason', 'Status', 'Refund'], [['C-0045', 'DS-000123', 'Damaged item', 'Under review', 'Not started'], ['C-0044', 'DS-000104', 'Wrong item', 'Item received', 'Waiting']]],
        ['note', 'Nothing is accepted automatically.']]),
      S('A21', 'Return case and quality check', 5, [['h', 'Case C-0045'],
        ['rows', null, [['Order', 'DS-000123'], ['Reason', 'Damaged item'], ['Photos', '2 files'], ['Item received', 'Not yet']]],
        ['rows', 'Quality check', [['Inspection due', 'Within 3 working days of receipt'], ['Decision', 'Restock, quarantine, destroy or return to distributor']]],
        ['btns', [['Record decision', 'Primary']]],
        ['note', 'A returned item cannot be sold again before the quality check. Time limits for non-defective returns: TBD.']]),
      S('A22', 'Distributor claims', 5, [['h', 'Distributor claims'],
        ['table', ['Claim', 'Distributor', 'PO and lot', 'Credit note', 'Status'], [['CL-0003', 'Distributor sample', 'PO-0006, Lot 5521', 'Not received', 'Open']]],
        ['note', 'Credit is recorded only when a real credit note is attached. Delay period: TBD.']])
    ]],
    ['3.7 Finance and reconciliation', [
      S('A23', 'Payments and collections', 6, [['h', 'Payments and collections'],
        ['table', ['Reference', 'Order', 'Held by', 'Gross', 'Fees', 'Net'], [['COD-0091', 'DS-000118', 'Carrier', 'EGP 640.00', 'UNKNOWN', 'UNKNOWN'], ['COD-0088', 'DS-000104', 'Company', 'EGP 285.00', 'EGP 10.00', 'EGP 275.00']]],
        ['note', 'Cash with the carrier is not counted as received by us. Unknown amounts stay unknown.']]),
      S('A24', 'Daily reconciliation', 6, [['h', 'Daily reconciliation'],
        ['table', ['Order', 'Statement', 'Fees', 'Net', 'Difference'], [['DS-000118', 'Carrier statement 11-20', 'UNKNOWN', 'UNKNOWN', 'Open']]],
        ['btns', [['Start investigation', 'Primary'], ['Add statement', 'Secondary']]],
        ['note', 'Differences are never settled automatically. An open difference starts an investigation.']]),
      S('A25', 'Weekly approval', 6, [['h', 'Weekly approval'],
        ['rows', null, [['Week', '2026-11-16 to 2026-11-22'], ['Open differences', 'UNKNOWN'], ['Escalation', 'After 2 working days']]],
        ['btns', [['Approve week', 'Primary'], ['Add correction', 'Secondary']]],
        ['note', 'Staff cannot approve losses or write-offs. A correction links to the original entry and leaves it unchanged.']]),
      S('A26', 'Refunds and disputes', 6, [['h', 'Refunds and disputes'], ['tabsrow', ['Refunds', 'Chargebacks'], 0],
        ['table', ['Refund', 'Case', 'Approved by', 'Paid', 'Proof'], [['RF-0002', 'C-0045', 'Waiting', 'No', 'Missing']]],
        ['note', 'A refund is closed only with proof of payment. Failed or late refunds are never retried automatically.']])
    ]],
    ['3.8 Reports and analytics', [
      S('A27', 'Pilot results', 7, [['h', 'Pilot results'],
        ['rows', null, [['SKUs on sale', 'Target 20 to 40'], ['Different buyers', 'Target 10 to 20'], ['Delivered and paid orders', 'Target 20 to 30 in 6 weeks'], ['Fixed costs', 'Shown separately'], ['Contribution of positive orders', 'UNKNOWN']]],
        ['note', 'Numbers without documents are not combined.']]),
      S('A28', 'Delivery and margin', 7, [['h', 'Delivery and margin'], ['tabsrow', ['Delivery by area', 'Margin by SKU'], 0],
        ['table', ['Area', 'Orders', 'Cost', 'Attempts', 'Outcome'], [['Area sample', 'UNKNOWN', 'UNKNOWN', 'UNKNOWN', 'UNKNOWN']]],
        ['note', 'Missing cost is UNKNOWN, never zero. Cash held by a carrier is not mixed with cash we received.']])
    ]],
    ['3.9 Users, audit and risk', [
      S('A29', 'Users and permissions', 8, [['h', 'Users and permissions'], ['btns', [['Add user', 'Primary']]],
        ['table', ['User', 'Role', 'Two-step', 'Finance access', 'Status'], [['Owner sample', 'Owner', 'On', 'Yes', 'Active'], ['Staff sample', 'Staff', 'On', 'Read only', 'Active']]],
        ['note', 'Every person has their own account. Access can be turned off at once.']]),
      S('A30', 'Security events', 8, [['h', 'Security events'],
        ['table', ['When', 'Who', 'What', 'Detail'], [['2026-11-22 10:14', 'Owner sample', 'Approved price', 'SKU 4892-A2'], ['2026-11-22 09:02', 'Staff sample', 'Signed in', 'Two-step passed']]],
        ['note', 'Events cannot be deleted. Retention period: TBD.']]),
      S('A31', 'Cash on delivery refusals', 8, [['h', 'Cash on delivery refusals'],
        ['table', ['Customer', 'Refusals', 'Real reason', 'Contacted', 'Decision'], [['Dr. Sample', '2', 'Customer changed mind', 'Yes', 'Owner to decide']]],
        ['btns', [['Keep cash on delivery', 'Primary'], ['Require prepayment', 'Secondary']]],
        ['note', 'No automatic limit or ban. The owner can require prepayment for a customer and review it later.']])
    ]]
  ];
  const out = await layoutGroups('05 Super Admin', 'Super Admin', groups, buildAdminScreen);
  return 'Super Admin built: ' + out.length + ' screens (' + out.join(', ') + ')';
}
