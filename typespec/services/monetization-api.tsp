using TypeSpec.Http;
using KPool.Common;

@service(#{ title: "k-pool Monetization API" })
@server("/api/v1/monetization", "Laravel route prefix from bootstrap/app.php.")
namespace KPool.MonetizationApi;

@doc("Authorization principal created for the original authenticated identity in the effective Account. This is not a billing account or a payment capability.")
model PrincipalSummary {
  principalIdentifier: Uuid;
  identityIdentifier: Uuid;
}

model ActivateMonetizationResponse {
  @statusCode statusCode: 201;
  @body body: PrincipalSummary;
}

model PrincipalConditionClause {
  field: "resource:accountId";
  operator: "eq" | "ne" | "in" | "not_in";
  value: string | string[];
}

model PrincipalPolicyStatement {
  effect: "allow" | "deny";
  actions: ("prepaid_top_up_create" | "principal_group_read" | "principal_group_manage" | "payment_method_register" | "card_registration_prepare" | "payment_method_read" | "payment_method_delete" | "bank_account_manage")[];
  resourceTypes: ("prepaid_top_up" | "principal_group" | "payment_method" | "bank_account")[];
  condition: { clauses: PrincipalConditionClause[] } | null;
}

model PrincipalPolicySummary {
  policyIdentifier: Uuid;
  name: string;
  statements: PrincipalPolicyStatement[];
}

model PrincipalSnapshot {
  principalIdentifier: Uuid;
  identityIdentifier: Uuid;
  status: "active" | "suspended" | "forced_stop";
  @doc("Number of Monetization principals belonging to the current account, including the current principal and suspended or forcibly stopped principals.")
  @minValue(1)
  accountPrincipalCount: int32;
  @doc("Granted policies deduplicated and ordered by policy identifier. This snapshot does not grant data access or override Deny or suspension.")
  policies: PrincipalPolicySummary[];
}

model GetCurrentPrincipalResponse {
  @statusCode statusCode: 200;
  @body body: PrincipalSnapshot;
}

interface ActivationOperations {
  @route("/activation")
  @useAuth(SessionCookieAuth)
  @post
  @doc("Explicitly enable Monetization for the original authenticated identity and current effective Account. No identity or account input is accepted. Requires active direct membership. Creates an account-level monetization record with purchase capability when one does not exist. All members join Default with General; Account Owners also join Owners with Owner. Duplicate enrollment returns 409 without restoring status or permissions. Does not enable payment, billing or settlement APIs.")
  activateMonetization(): ActivateMonetizationResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | ConflictProblemResponse | CsrfTokenMismatchProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;
}

interface PrincipalOperations {
  @route("/principal/me")
  @useAuth(SessionCookieAuth)
  @get
  @doc("Return the original authenticated identity's Monetization principal for the current effective Account. No arbitrary account selection is accepted. Returns 404 when not enabled. Account, Account Principal and Monetization Principal suspension does not prevent reading this snapshot. Does not require group management permissions.")
  getCurrentPrincipal(): GetCurrentPrincipalResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;
}

model PrincipalGroupMember {
  principalIdentifier: Uuid;
  identityIdentifier: Uuid;
  identityName: string;
  email: string;
  status: "active" | "suspended" | "forced_stop";
}

model PrincipalGroup {
  principalGroupIdentifier: Uuid;
  accountIdentifier: Uuid;
  name: string;
  description: string | null;
  roleIdentifiers: Uuid[];
  isDefault: boolean;
  members: PrincipalGroupMember[];
}

model ListPrincipalGroupsResponse {
  @statusCode statusCode: 200;
  @body body: { principalGroups: PrincipalGroup[]; };
}

model ListMembersResponse {
  @statusCode statusCode: 200;
  @body body: { members: PrincipalGroupMember[]; };
}

model PrincipalGroupMembersUpdate {
  principalGroupIdentifier: Uuid;
  principalIdentifiers: Uuid[];
}
model PrincipalStatusUpdate {
  principalIdentifier: Uuid;
  status: "active" | "suspended" | "forced_stop";
}
model UpdatePrincipalGroupMembersRequest {
  principalGroups?: PrincipalGroupMembersUpdate[];
  principalStatuses?: PrincipalStatusUpdate[];
}
model UpdatedPrincipalGroup {
  principalGroupIdentifier: Uuid;
  accountIdentifier: Uuid;
  name: string;
  description: string | null;
  isDefault: boolean;
  memberCount: int32;
}
model UpdatePrincipalGroupMembersResponse {
  @statusCode statusCode: 200;
  @body body: { principalGroups: UpdatedPrincipalGroup[]; principalStatuses: PrincipalStatusUpdate[]; };
}

interface PrincipalManagementOperations {
  @route("/principal-groups/members")
  @useAuth(SessionCookieAuth)
  @patch
  @doc("Atomically replace only specified groups' memberships and specified Principals' statuses in the effective Account. Omitted groups and statuses are preserved. Requires fresh principal_group_manage permission and active reachable operator. Rejects foreign/missing targets with 404 and duplicate identifiers with 422. forced_stop transitions are forbidden (409), but resending the current status is allowed. Validates the complete proposed state before saving: at least one reachable active Owner-role Principal with effective management permission and no overriding Deny must remain. A successor may be granted management while the previous manager is removed/suspended in the same update. Last-manager loss returns 409 with code last_active_manager; forbidden status changes return 409 with code principal_status_change_forbidden. Changes invalidate Identity/Account authorization context after commit. Does not enable business payment APIs.")
  updatePrincipalGroupMembers(@body body: UpdatePrincipalGroupMembersRequest): UpdatePrincipalGroupMembersResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | ConflictProblemResponse | UnprocessableEntityProblemResponse | CsrfTokenMismatchProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;

  @route("/principal-groups")
  @useAuth(SessionCookieAuth)
  @get
  @doc("List the current effective Account's groups in created-at/identifier order, including Owners and Default groups. Members and roles are ordered by identifier and scoped to the Account (system roles are included). Requires active Account/Account Principal/Monetization Principal and principal_group_manage permission. No arbitrary Account or Principal selection is accepted. Does not create authorization data. Empty collections are arrays.")
  listPrincipalGroups(): ListPrincipalGroupsResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;

  @route("/members")
  @useAuth(SessionCookieAuth)
  @get
  @doc("List enrolled Monetization Principals in the current effective Account ordered by identifier, including suspended and forced-stop candidates. Unenrolled identities are excluded. Requires principal_group_manage permission and an active executing Principal and Account. Selection follows effective Account switching and cannot reuse the original Account's permissions. No data is created by this read.")
  listMembers(): ListMembersResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;
}

@doc("Supported currency codes used by monetization value objects.")
enum CurrencyCode {
  JPY,
  USD,
  KRW,
}

@doc("ISO 3166-1 alpha-2 country code accepted by the app. New connected accounts are only created for countries supported by the Stripe platform.")
@pattern("^[A-Z]{2}$")
scalar SellerOnboardingCountryCode extends string;

@doc("Capabilities granted to a monetization account.")
enum MonetizationCapability {
  purchase,
  sell,
  receive_payout,
}

@doc("Supported payment method types.")
enum PaymentMethodType {
  card,
}

@doc("Account holder classification for payout accounts.")
enum AccountHolderType {
  individual,
  company,
}

@doc("Payment lifecycle status.")
enum PaymentStatus {
  pending,
  authorized,
  captured,
  partially_refunded,
  refunded,
  failed,
}

@doc("Invoice lifecycle status.")
scalar InvoiceStatus extends string;

@doc("Settlement batch status.")
enum SettlementStatus {
  pending,
  processing,
  paid,
  failed,
}

@doc("Transfer execution status.")
enum TransferStatus {
  pending,
  sent,
  failed,
}

alias EmptyJsonArray = unknown[];

@doc("Seller onboarding URL payload.")
model SellerOnboardingSummary {
  @doc("Stripe onboarding URL.")
  onboardingUrl: string;
}

@doc("Current payment method managed by the monetization account.")
model PaymentMethodSummary {
  @doc("Internal payment method identifier.")
  paymentMethodIdentifier: Uuid;
  @doc("Payment method type.")
  type: PaymentMethodType;
  @doc("Card brand returned from metadata.")
  brand?: string | null;
  @doc("Last four digits returned from metadata.")
  last4?: string | null;
  @doc("Expiration month returned from metadata.")
  expMonth?: int32 | null;
  @doc("Expiration year returned from metadata.")
  expYear?: int32 | null;
  @doc("Whether the current payment method is the default one.")
  isDefault: boolean;
  status: "active" | "inactive";
  @doc("Null for current cards.")
  archivedAt: utcDateTime | null;
}

@doc("Deleted payment method information retained for history display.")
model ArchivedPaymentMethodSummary {
  paymentMethodIdentifier: Uuid;
  type: PaymentMethodType;
  brand: string | null;
  last4: string | null;
  archivedAt: utcDateTime;
}

@doc("Payment snapshot returned by authorize/capture/refund commands.")
model PaymentSummary {
  @doc("Payment identifier.")
  paymentId: Uuid;
  @doc("Order identifier.")
  orderIdentifier: Uuid;
  @doc("Buyer monetization account identifier.")
  buyerMonetizationAccountIdentifier: Uuid;
  @doc("Authorized payment amount.")
  amount: int32;
  @doc("Currency for the payment amount.")
  currency: CurrencyCode;
  @doc("Payment method identifier.")
  paymentMethodIdentifier: Uuid;
  @doc("Current payment status.")
  status: PaymentStatus;
  @doc("Creation timestamp.")
  createdAt: Timestamp;
  @doc("Authorization timestamp.")
  authorizedAt?: Timestamp | null;
  @doc("Capture timestamp.")
  capturedAt?: Timestamp | null;
  @doc("Failure timestamp.")
  failedAt?: Timestamp | null;
  @doc("Failure reason when the payment failed.")
  failureReason?: string | null;
  @doc("Total refunded amount.")
  refundedAmount: int32;
  @doc("Currency for the refunded amount.")
  refundedCurrency: CurrencyCode;
  @doc("Timestamp of the latest refund.")
  lastRefundedAt?: Timestamp | null;
  @doc("Reason for the latest refund.")
  lastRefundReason?: string | null;
}

@doc("Authorized payment with payment method display information.")
model AuthorizedPaymentSummary extends PaymentSummary {
  @doc("Payment method type.")
  paymentMethodType: PaymentMethodType;
  @doc("Card brand loaded from the payment method metadata.")
  paymentMethodBrand: string | null;
  @doc("Last four digits for masked payment method display.")
  paymentMethodLast4: string | null;
}

@doc("Invoice snapshot returned by create/record-payment commands.")
model InvoiceSummary {
  @doc("Invoice identifier.")
  invoiceIdentifier: Uuid;
  @doc("Order identifier.")
  orderIdentifier: Uuid;
  @doc("Buyer monetization account identifier.")
  buyerMonetizationAccountIdentifier: Uuid;
  @doc("Subtotal amount before discount and tax.")
  subtotal: int32;
  @doc("Discount amount applied to the invoice.")
  discountAmount: int32;
  @doc("Tax amount applied to the invoice.")
  taxAmount: int32;
  @doc("Total invoice amount.")
  total: int32;
  @doc("Invoice currency.")
  currency: CurrencyCode;
  @doc("Current invoice status.")
  status: InvoiceStatus;
  @doc("Issuance timestamp.")
  issuedAt: Timestamp;
  @doc("Payment due timestamp.")
  dueDate: Timestamp;
  @doc("Payment completion timestamp.")
  paidAt?: Timestamp | null;
}

@doc("Settlement batch result returned after settling revenue.")
model SettlementResultSummary {
  @doc("Settlement batch identifier.")
  settlementBatchIdentifier: Uuid;
  @doc("Beneficiary monetization account identifier.")
  monetizationAccountIdentifier: Uuid;
  @doc("Settlement currency.")
  currency: CurrencyCode;
  @doc("Gross settled amount.")
  grossAmount: int32;
  @doc("Aggregated fee amount.")
  feeAmount: int32;
  @doc("Net amount to transfer.")
  netAmount: int32;
  @doc("Settlement batch status.")
  status: SettlementStatus;
  @doc("Settlement period start timestamp.")
  periodStart: Timestamp;
  @doc("Settlement period end timestamp.")
  periodEnd: Timestamp;
  @doc("Transfer identifier created for the batch.")
  transferIdentifier: Uuid;
  @doc("Transfer status.")
  transferStatus: TransferStatus;
}

@doc("Invoice line request item.")
model InvoiceLineRequestItem {
  @doc("Line item description.")
  description: string;
  @doc("Unit price amount.")
  unitPriceAmount: int32;
  @doc("Purchased quantity.")
  quantity: int32;
}

@doc("Tax line request item.")
model InvoiceTaxLineRequestItem {
  @doc("Tax label.")
  label: string;
  @doc("Tax rate percentage.")
  rate: int32;
  @doc("Whether the tax is inclusive.")
  inclusive: boolean;
}

@doc("Paid amount entry used during settlement.")
model PaidAmountRequestItem {
  @doc("Paid amount.")
  amount: int32;
  @doc("Currency for the paid amount.")
  currency: CurrencyCode;
}

@doc("Request body for onboarding a seller.")
model OnboardSellerRequestBody {
  @doc("Country code used for Stripe onboarding. The email is taken from the effective K-POOL account.")
  countryCode: SellerOnboardingCountryCode;
}

@doc("Request body for registering a payment method.")
model RegisterPaymentMethodRequestBody {
  @maxLength(255)
  @pattern("^seti_[A-Za-z0-9]+$")
  setupIntentIdentifier: string;
}

@doc("Request body for authorizing a payment.")
model AuthorizePaymentRequestBody {
  @doc("Order identifier.")
  orderId: Uuid;
  @doc("Buyer monetization account identifier.")
  buyerMonetizationAccountId: Uuid;
  @doc("Payment amount.")
  amount: int32;
  @doc("Payment currency.")
  currency: CurrencyCode;
  @doc("Payment method identifier.")
  paymentMethodId: Uuid;

}

@doc("Request body for refunding a payment.")
model RefundPaymentRequestBody {
  @doc("Refund amount.")
  refundAmount: int32;
  @doc("Refund currency.")
  refundCurrency: CurrencyCode;
  @doc("Refund reason.")
  reason: string;
}

@doc("Request body for creating an invoice.")
model CreateInvoiceRequestBody {
  @doc("Order identifier.")
  orderIdentifier: Uuid;
  @doc("Buyer monetization account identifier.")
  buyerMonetizationAccountIdentifier: Uuid;
  @doc("Invoice lines.")
  lines: InvoiceLineRequestItem[];
  @doc("Shipping cost amount.")
  shippingCostAmount: int32;
  @doc("Invoice currency.")
  currency: CurrencyCode;
  @doc("Optional discount percentage.")
  discountPercentage?: int32 | null;
  @doc("Optional discount code.")
  discountCode?: string | null;
  @doc("Optional tax lines.")
  taxLines?: InvoiceTaxLineRequestItem[] | null;
  @doc("Seller country code.")
  sellerCountry: string;
  @doc("Whether the seller is tax registered.")
  sellerRegistered: boolean;
  @doc("Whether a qualified invoice is required.")
  qualifiedInvoiceRequired: boolean;
  @doc("Buyer country code.")
  buyerCountry: string;
  @doc("Whether the buyer is a business.")
  buyerIsBusiness: boolean;
  @doc("Whether the invoice is paid by card.")
  paidByCard: boolean;
  @doc("Optional seller registration number.")
  registrationNumber?: string | null;
}

@doc("Request body for recording a payment against an invoice.")
model RecordPaymentRequestBody {
  @doc("Captured payment identifier.")
  paymentIdentifier: Uuid;
}

@doc("Request body for settling revenue.")
model SettleRevenueRequestBody {
  @doc("Settlement schedule identifier.")
  settlementScheduleId: Uuid;
  @doc("Paid amount breakdown used for settlement.")
  paidAmounts: PaidAmountRequestItem[];
  @doc("Gateway fee rate percentage.")
  gatewayFeeRate: int32;
  @doc("Platform fee rate percentage.")
  platformFeeRate: int32;
  @doc("Optional fixed fee amount.")
  fixedFeeAmount?: int32 | null;
  @doc("Currency for the optional fixed fee.")
  fixedFeeCurrency?: CurrencyCode | null;
  @doc("Settlement period start date.")
  periodStart: DateString;
  @doc("Settlement period end date.")
  periodEnd: DateString;
}

@doc("Response returned when seller onboarding succeeds.")
model OnboardSellerResponse {
  @statusCode statusCode: 200;
  @header cacheControl: "no-store";
  @body body: SellerOnboardingSummary;
}

@doc("Response returned when a payment method is registered.")
model RegisterPaymentMethodResponse {
  @statusCode statusCode: 200;
  @body body: PaymentMethodSummary;
}

@doc("Response returned when a command succeeds without a payload.")
model OkEmptyArrayResponse {
  @statusCode statusCode: 200;
  @body body: EmptyJsonArray;
}

@doc("Response returned when a payment command creates a payment.")
model CreatedPaymentResponse {
  @statusCode statusCode: 201;
  @body body: AuthorizedPaymentSummary;
}

@doc("Response returned when a payment command succeeds.")
model OkPaymentResponse {
  @statusCode statusCode: 200;
  @body body: PaymentSummary;
}

@doc("Response returned when an invoice is created.")
model CreateInvoiceResponse {
  @statusCode statusCode: 201;
  @body body: InvoiceSummary;
}

@doc("Response returned when an invoice command succeeds.")
model OkInvoiceResponse {
  @statusCode statusCode: 200;
  @body body: InvoiceSummary;
}

@doc("Response returned when revenue settlement succeeds.")
model SettleRevenueResponse {
  @statusCode statusCode: 201;
  @body body: SettlementResultSummary;
}

model BankAccountSummary {
  payoutAccountIdentifier: Uuid;
  bankName: string | null;
  @maxLength(4) last4: string | null;
  @doc("Currency code returned by Stripe, without conversion to the platform currency enum.")
  currency: string | null;
  @doc("Stripe default_for_currency, not a platform-selected global default.")
  isDefault: boolean;
}
model BankAccounts {
  @doc("Independently synchronized from Stripe account.updated; registration alone does not enable payouts.")
  canReceivePayout: boolean;
  @doc("Active synchronized banks ordered by internal identifier; deleted banks are omitted.")
  bankAccounts: BankAccountSummary[];
  @doc("Countries available for Stripe onboarding, filtered to app country codes. Omitted if no choice is needed or Stripe country availability could not be loaded.")
  onboardingCountryCodes?: SellerOnboardingCountryCode[];
}
model GetBankAccountsResponse {
  @statusCode statusCode: 200;
  @header cacheControl: "no-store";
  @body body: BankAccounts;
}
@useAuth(SessionCookieAuth)
interface BankAccountQueries {
  @get @route("/bank-accounts")
  @doc("Read masked banks and payout capability for the effective Account. Requires active reachable Principal, bank_account_manage permission, and session-bound recent authentication (401 recent_authentication_required). If there are no active synchronized bank accounts, bankAccounts is empty. No holder name, full bank number or Stripe identifiers are returned. Bank account status is read from synchronized state; a Stripe redirect does not complete registration.")
  getBankAccounts(): GetBankAccountsResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;
}

model PrepareCardRegistrationRequestBody {
  @maxLength(255)
  @pattern("^pm_[A-Za-z0-9]{7,}$")
  paymentMethodIdentifier: string;
}

model PrepareCardRegistrationConflictProblem {
  ...OmitProperties<ProblemDetails, "code">;
  code: "payment_method_already_exists" | "card_registration_rejected";
}

model PrepareCardRegistrationConflictResponse {
  @statusCode statusCode: 409;
  @body body: PrepareCardRegistrationConflictProblem;
}

model CardRegistrationPreparation {
  @pattern("^seti_[A-Za-z0-9]+$")
  setupIntentIdentifier: string;

  @minLength(1)
  clientSecret: string;
}

model PrepareCardRegistrationResponse {
  @statusCode statusCode: 201;
  @body body: CardRegistrationPreparation;
}
model ListPaymentMethodsResponse {
  @statusCode statusCode: 200;
  @body body: { paymentMethods: PaymentMethodSummary[]; };
}
model GetPaymentMethodResponse {
  @statusCode statusCode: 200;
  @body body: PaymentMethodSummary | ArchivedPaymentMethodSummary;
}
model DeletePaymentMethodResponse { @statusCode statusCode: 204; }

@useAuth(SessionCookieAuth)
interface PaymentMethodOperations {
  @post @route("/payment-methods/setup-intents")
  @doc("Compare a new unattached Stripe PaymentMethod against cards in the effective Account before creating a card-only off-session SetupIntent. Requires card_registration_prepare permission and recent authentication. Only the PaymentMethod identifier is accepted. A duplicate returns 409 with code payment_method_already_exists without creating a SetupIntent. Otherwise use the returned clientSecret only with Stripe.js.")
  prepareCardRegistration(@body body: PrepareCardRegistrationRequestBody): PrepareCardRegistrationResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | PrepareCardRegistrationConflictResponse | UnprocessableEntityProblemResponse | CsrfTokenMismatchProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;

  @post @route("/payment-methods")
  @doc("Complete a successful Stripe setup. Requires payment_method_register permission and recent authentication. Stripe success, off-session usage, Customer and attached card are rechecked server-side. Non-success/foreign/detached methods return 409 code card_registration_rejected. Repeating completion for the same active card returns the same internal ID (200). First card becomes default. On 503 retry this completion; never submit PAN/CVC or clientSecret. Refresh recent authentication and retry on 401 recent_authentication_required.")
  registerPaymentMethod(@body body: RegisterPaymentMethodRequestBody): RegisterPaymentMethodResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | ConflictProblemResponse | UnprocessableEntityProblemResponse | CsrfTokenMismatchProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;

  @get @route("/payment-methods")
  @doc("List only current cards for the effective Account, ordered by internal ID. Requires an active reachable Principal with payment_method_read permission. Empty registration is paymentMethods: []. Archive rows are excluded. Requires session-bound recent authentication (401 code recent_authentication_required).")
  listPaymentMethods(): ListPaymentMethodsResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;

  @get @route("/payment-methods/{paymentMethodIdentifier}")
  @doc("Resolve a past payment's unchanged internal payment-method ID from current data or deletion archive in the effective Account. Requires payment_method_read permission. Foreign/missing IDs return 404. archivedAt records when card information was archived, not when a payment occurred. Archive records cannot be used for new payments.")
  getPaymentMethod(@path paymentMethodIdentifier: Uuid): GetPaymentMethodResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | UnprocessableEntityProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;

  @delete @route("/payment-methods/{paymentMethodIdentifier}")
  @doc("Detach and archive one card, then delete current data atomically in an Action-owned DB transaction. Requires payment_method_delete permission and recent authentication. Last card may be deleted. Deleting the default promotes the lowest-ID remaining active card; no default remains when none is active. External detach is not atomic with DB: on 503/500 retry the same DELETE; already detached cards proceed to archive, and an already archived ID in this Account returns 204. Foreign/missing IDs return 404; a card attached to a different Customer returns 409. No primary-selection API is added.")
  deletePaymentMethod(@path paymentMethodIdentifier: Uuid): DeletePaymentMethodResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | ConflictProblemResponse | UnprocessableEntityProblemResponse | CsrfTokenMismatchProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;
}

@route("/payments")
interface MonetizationPaymentOperations {
  @post
  @route("/authorize")
  @doc("Authorize a payment for an order.")
  authorizePayment(
    @body body: AuthorizePaymentRequestBody,
  ): CreatedPaymentResponse | KPool.Common.UnauthorizedProblemResponse | KPool.Common.ConflictProblemResponse | KPool.Common.UnprocessableEntityProblemResponse | KPool.Common.InternalServerErrorProblemResponse | KPool.Common.CsrfTokenMismatchProblemResponse | KPool.Common.TooManyRequestsProblemResponse | KPool.Common.ServiceUnavailableProblemResponse;

  @post
  @route("/{paymentId}/capture")
  @doc("Capture a previously authorized payment.")
  capturePayment(
    @path paymentId: Uuid,
  ): OkPaymentResponse | KPool.Common.UnauthorizedProblemResponse | KPool.Common.NotFoundProblemResponse | KPool.Common.ConflictProblemResponse | KPool.Common.UnprocessableEntityProblemResponse | KPool.Common.InternalServerErrorProblemResponse | KPool.Common.CsrfTokenMismatchProblemResponse | KPool.Common.TooManyRequestsProblemResponse | KPool.Common.ServiceUnavailableProblemResponse;

  @post
  @route("/{paymentId}/refund")
  @doc("Refund a captured payment.")
  refundPayment(
    @path paymentId: Uuid,
    @body body: RefundPaymentRequestBody,
  ): OkPaymentResponse | KPool.Common.UnauthorizedProblemResponse | KPool.Common.NotFoundProblemResponse | KPool.Common.ConflictProblemResponse | KPool.Common.UnprocessableEntityProblemResponse | KPool.Common.InternalServerErrorProblemResponse | KPool.Common.CsrfTokenMismatchProblemResponse | KPool.Common.TooManyRequestsProblemResponse | KPool.Common.ServiceUnavailableProblemResponse;
}

@route("/invoices")
interface MonetizationBillingOperations {
  @post
  @doc("Create an invoice for an order.")
  createInvoice(
    @body body: CreateInvoiceRequestBody,
  ): CreateInvoiceResponse | KPool.Common.UnauthorizedProblemResponse | KPool.Common.UnprocessableEntityProblemResponse | KPool.Common.InternalServerErrorProblemResponse | KPool.Common.CsrfTokenMismatchProblemResponse | KPool.Common.TooManyRequestsProblemResponse | KPool.Common.ServiceUnavailableProblemResponse;

  @post
  @route("/{invoiceId}/record-payment")
  @doc("Record a captured payment against an invoice.")
  recordPayment(
    @path invoiceId: Uuid,
    @body body: RecordPaymentRequestBody,
  ): OkInvoiceResponse | KPool.Common.UnauthorizedProblemResponse | KPool.Common.NotFoundProblemResponse | KPool.Common.ConflictProblemResponse | KPool.Common.UnprocessableEntityProblemResponse | KPool.Common.InternalServerErrorProblemResponse | KPool.Common.CsrfTokenMismatchProblemResponse | KPool.Common.TooManyRequestsProblemResponse | KPool.Common.ServiceUnavailableProblemResponse;
}

@route("/")
interface MonetizationSettlementOperations {
  @post
  @route("/transfers/{transferId}/execute")
  @doc("Execute a pending transfer.")
  executeTransfer(
    @path transferId: Uuid,
  ): OkEmptyArrayResponse | KPool.Common.UnauthorizedProblemResponse | KPool.Common.NotFoundProblemResponse | KPool.Common.UnprocessableEntityProblemResponse | KPool.Common.InternalServerErrorProblemResponse | KPool.Common.CsrfTokenMismatchProblemResponse | KPool.Common.TooManyRequestsProblemResponse | KPool.Common.ServiceUnavailableProblemResponse;

  @post
  @route("/settlements/settle-revenue")
  @doc("Create a settlement batch and transfer from paid amounts.")
  settleRevenue(
    @body body: SettleRevenueRequestBody,
  ): SettleRevenueResponse | KPool.Common.UnauthorizedProblemResponse | KPool.Common.NotFoundProblemResponse | KPool.Common.UnprocessableEntityProblemResponse | KPool.Common.InternalServerErrorProblemResponse | KPool.Common.CsrfTokenMismatchProblemResponse | KPool.Common.TooManyRequestsProblemResponse | KPool.Common.ServiceUnavailableProblemResponse;
}

model BankAccountManagementLinkResponse {
  @statusCode statusCode: 200;
  @header cacheControl: "no-store";
  @body body: { managementUrl: string; };
}

interface BankAccountLinkOperations {
  @post
  @route("/bank-accounts/onboarding-links")
  @useAuth(SessionCookieAuth)
  @doc("Start or resume Express onboarding for the session's effective Monetization Account. Requires active reachable Principal, bank_account_manage permission (Owner by default), and recent authentication within 10 minutes in the same login session. Unauthorized permission/access returns 403, missing/expired recent authentication returns 401 with code recent_authentication_required; neither calls Stripe. Every issuance rechecks authorization. Target Account and connected Account IDs cannot be selected by the caller. Return and refresh URLs are server-managed FRONTEND_URL + /admin/monetization/bank-accounts; refresh returns to that screen to request another link with the same checks, never automatically reissues via GET. Links are not cached or logged. Stripe handles authentication and bank modification/deletion after navigation.")
  onboardSeller(@body body: OnboardSellerRequestBody): OnboardSellerResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | UnprocessableEntityProblemResponse | CsrfTokenMismatchProblemResponse | TooManyRequestsProblemResponse | ServiceUnavailableProblemResponse | InternalServerErrorProblemResponse;

  @post
  @route("/bank-accounts/management-links")
  @useAuth(SessionCookieAuth)
  @doc("Issue a fresh single-use Express Dashboard Login Link for the connected Account bound to the session's effective Monetization Account. Same fresh authorization and session-bound recent authentication as onboarding, including reissuance after expiry/use. No target ID, redirect URL, or bank data is accepted. Returns 403 for denied access, 401 recent_authentication_required before Stripe for invalid step-up, and 409 if no connected Account exists. Navigate to payout bank settings inside Stripe; available change/delete operations depend on Stripe's Japanese Account conditions. Link is not stored or logged.")
  createBankAccountManagementLink(): BankAccountManagementLinkResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | ConflictProblemResponse | CsrfTokenMismatchProblemResponse | TooManyRequestsProblemResponse | ServiceUnavailableProblemResponse | InternalServerErrorProblemResponse;
}
@doc("USD cents. Business limits are deployment-configured; no guessed limits are applied. Invalid or absent limit configuration disables new top-ups with 503.")
@minValue(1)
@maxValue(99999999)
scalar TopUpCents extends int64;

model StartPrepaidTopUpRequest {
  paymentMethodIdentifier: Uuid;
  amount: TopUpCents;
  @pattern("^[A-Za-z0-9_-]{1,128}$")
  idempotencyKey: string;
}

model PrepaidTopUpSummary {
  topUpIdentifier: Uuid;
  paymentIntentIdentifier: string;
  accountSnapshotIdentifier: Uuid;
  amount: TopUpCents;
  currency: "USD";
}
model TopUpRequiresAction extends PrepaidTopUpSummary {
  status: "requires_action";
  @doc("Only returned to a freshly authorized charge caller requiring card authentication. Do not put in URLs, logs or persistent browser storage.")
  @minLength(1) clientSecret: string;
}
model TopUpPending extends PrepaidTopUpSummary {
  @doc("Payment processing or provider success awaiting authoritative server confirmation and ledger publication (#1017). This does not assert a credited balance.")
  status: "pending";
}
model TopUpRejected extends PrepaidTopUpSummary { status: "rejected"; }
model TopUpCreatedResponse { @header cacheControl: "no-store"; @statusCode statusCode: 201; @body body: TopUpRequiresAction; }
model TopUpResumedResponse { @header cacheControl: "no-store"; @statusCode statusCode: 200; @body body: TopUpRequiresAction; }
model TopUpPendingResponse { @header cacheControl: "no-store"; @statusCode statusCode: 202; @body body: TopUpPending; }
model TopUpRejectedResponse { @header cacheControl: "no-store"; @statusCode statusCode: 402; @body body: TopUpRejected; }

interface PrepaidTopUpOperations {
  @route("/prepaid-top-ups")
  @useAuth(SessionCookieAuth)
  @post
  @doc("Start or resume a card top-up in the effective Account resolved by the server. Requires a reachable active Monetization Principal, fresh prepaid_top_up_create permission (explicit Deny wins) and recent K-Pool session authentication. Internal registered card ID only; Customer and PaymentMethod are resolved and checked server-side. New requests pin the latest approved saved Account snapshot before any Stripe call. Missing approved snapshot returns 409 code approved_account_snapshot_required; save account information first. Same Account/key and inputs reuse the original top-up, snapshot and PaymentIntent; differing amount/card returns 409 code top_up_idempotency_conflict. The request is committed before provider I/O; retry 503 or unknown responses only with the SAME key/inputs. Unknown requests older than 23h fail closed with 503 for operational reconciliation (Stripe may prune its idempotency keys after 24h). 201 creates a request requiring card authentication; 200 resumes that request; 202 waits for payment/server confirmation, including successful provider payments; 402 reports rejection/cancellation without crediting balance. Session step-up (401 code recent_authentication_required) is separate from card authentication. Invalid/unavailable/foreign cards return 409 code invalid_payment_method. Business amount rejection is 422 code top_up_amount_out_of_range; malformed input is also 422. All responses use Cache-Control: no-store. No balance credit, receipt/invoice creation or new payment on retry. Existing order PaymentIntents and SetupIntents are unchanged.")
  startPrepaidTopUp(@body body: StartPrepaidTopUpRequest): TopUpCreatedResponse | TopUpResumedResponse | TopUpPendingResponse | TopUpRejectedResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | ConflictProblemResponse | UnprocessableEntityProblemResponse | CsrfTokenMismatchProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;
}
