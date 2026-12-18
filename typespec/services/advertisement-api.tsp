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
  @doc("Number of Advertisement principals belonging to the current account, including the current principal and suspended or forcibly stopped principals.")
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
  @doc("Atomically replace only specified groups' memberships and specified Principals' statuses in the effective Account. Omitted groups and statuses are preserved. Requires fresh principal_group_manage permission and active reachable operator. Rejects foreign/missing targets with 404 and duplicate identifiers with 422. forced_stop transitions are forbidden (409), but resending the current status is allowed. Validates the complete proposed state before saving: at least one reachable active Owner-role Principal with effective management permission and no overriding Deny must remain. A successor may be granted management while the previous manager is removed/suspended in the same update. Last-manager loss returns 409 with code last_active_manager; forbidden status changes return 409 with code principal_status_change_forbidden. Does not edit roles, policies or other services.")
  updatePrincipalGroupMembers(@body body: UpdatePrincipalGroupMembersRequest): UpdatePrincipalGroupMembersResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | ConflictProblemResponse | UnprocessableEntityProblemResponse | CsrfTokenMismatchProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;

  @route("/principal-groups")
  @useAuth(SessionCookieAuth)
  @get
  @doc("List the current effective Account's groups in created-at/identifier order, including Owners and Default groups. Members and roles are ordered by identifier and scoped to the Account (system roles are included). Requires active corporation Account, direct Account membership and active Advertisement Principal and principal_group_manage permission. No arbitrary Account or Principal selection is accepted. Does not create authorization data. Empty collections are arrays.")
  listPrincipalGroups(): ListPrincipalGroupsResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;

  @route("/members")
  @useAuth(SessionCookieAuth)
  @get
  @doc("List enrolled Advertisement Principals in the current effective Account ordered by identifier, including suspended and forced-stop candidates. Unenrolled identities are excluded. Requires principal_group_manage permission and active direct membership in a corporation Account and an active executing Principal. Selection follows effective Account switching and cannot reuse the original Account's permissions. No data is created by this read.")
  listMembers(): ListMembersResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;
}
