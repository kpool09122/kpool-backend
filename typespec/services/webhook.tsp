using TypeSpec.Http;

@service(#{ title: "k-pool Webhook API" })
@server("/webhook", "Laravel route prefix from bootstrap/app.php.")
namespace KPool.WebhookApi;

model StripeWebhookSuccessResponse {
  @statusCode statusCode: 200;
  @body body: { status: "accepted" | "ignored"; };
}
model StripeWebhookInvalidResponse {
  @statusCode statusCode: 400;
  @body body: { status: "invalid_event" | "invalid_account"; };
}

@route("/stripe/connect")
interface StripeWebhookOperations {
  @post
  @doc("Verify the Stripe signature and timestamp using the Connect endpoint secret. Process account.updated for payout capability. Bank notifications fetch all current bank accounts from Stripe. Creation and update events write the banks in the current Stripe snapshot. Deletion events deactivate the referenced bank only after it is absent from that snapshot and update any changed defaults on remaining synchronized banks. Duplicate or reordered notifications do not restore deleted banks. Non-bank external accounts and unsupported events do not change bank data. Unmapped connected Accounts are acknowledged without writes. A missing webhook secret returns 500. Bank account retrieval and persistence failures return 500 and roll back the transaction. Never log the webhook payload.")
  receiveStripeWebhook(
    @header("Stripe-Signature") stripeSignature: string,
    @body body: unknown,
  ): StripeWebhookSuccessResponse | StripeWebhookInvalidResponse | KPool.Common.InternalServerErrorProblemResponse;
}
