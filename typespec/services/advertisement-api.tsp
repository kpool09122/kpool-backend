using TypeSpec.Http;
using KPool.Common;

@service(#{ title: "k-pool Advertisement API" })
@server("/api/v1/advertisement", "Laravel route prefix from bootstrap/app.php.")
namespace KPool.AdvertisementApi;

@doc("Authorization principal created for the original authenticated identity in the effective Account. This is not a billing account or a payment capability.")
model PrincipalSummary {
  principalIdentifier: Uuid;
  identityIdentifier: Uuid;
}

model ActivateAdvertisementResponse {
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
  actions: ("principal_group_read" | "principal_group_manage")[];
  resourceTypes: ("principal_group")[];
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
  @doc("Explicitly enable Advertisement for the original authenticated identity and current effective Account. No identity or account input is accepted. Requires an active corporation Account and active direct membership. All members join Default with General; Account Owners also join Owners with Owner. Duplicate enrollment returns 409 without restoring status or permissions. Does not register an advertiser, review documents, register cards or authorize ad publication.")
  activateAdvertisement(): ActivateAdvertisementResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | ConflictProblemResponse | CsrfTokenMismatchProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;
}

interface PrincipalOperations {
  @route("/principal/me")
  @useAuth(SessionCookieAuth)
  @get
  @doc("Return the original authenticated identity's Advertisement principal for the current effective Account. No arbitrary account selection is accepted. Requires direct membership in the selected corporation Account (403 otherwise); returns 404 when eligible but not enabled. Account, Account Principal and Advertisement Principal suspension does not prevent reading this snapshot. Does not require group management permissions.")
  getCurrentPrincipal(): GetCurrentPrincipalResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;
}
