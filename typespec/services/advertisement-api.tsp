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
  actions: ("principal_group_read" | "principal_group_manage" | "image_read" | "image_upload" | "image_delete" | "advertisement_create" | "advertisement_read" | "advertisement_update" | "advertisement_delete")[];
  resourceTypes: ("principal_group" | "image" | "advertisement")[];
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
  @doc("Explicitly enable Advertisement for the original authenticated identity and current effective Account. No identity or account input is accepted. Requires an active corporation Account and active direct membership. All members join Default with General; Account Owners also join Owners with Owner and Administrator with Administrator (image read/upload/delete and advertisement create/read/update/delete). All activations prepare the Administrator group but do not add general members to it. Duplicate enrollment returns 409 without restoring status or permissions. Does not register an advertiser, review documents, register cards or authorize ad publication.")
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
  @doc("List the current effective Account's groups in created-at/identifier order, including Owners, Default and Administrator groups. Members and roles are ordered by identifier and scoped to the Account (system roles are included). Requires active corporation Account, direct Account membership and active Advertisement Principal and principal_group_manage permission. No arbitrary Account or Principal selection is accepted. Does not create authorization data. Empty collections are arrays.")
  listPrincipalGroups(): ListPrincipalGroupsResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;

  @route("/members")
  @useAuth(SessionCookieAuth)
  @get
  @doc("List enrolled Advertisement Principals in the current effective Account ordered by identifier, including suspended and forced-stop candidates. Unenrolled identities are excluded. Requires principal_group_manage permission and active direct membership in a corporation Account and an active executing Principal. Selection follows effective Account switching and cannot reuse the original Account's permissions. No data is created by this read.")
  listMembers(): ListMembersResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;
}


model UploadedImage {
  imageIdentifier: Uuid;
  @doc("Relative API URL for authenticated image retrieval.")
  imageUrl: string;
  uploadedAt: utcDateTime;
}
model UploadImageRequest {
  @doc("Raw base64 (not a data URL) of JPEG, PNG or WebP, at most 5 MiB decoded and 6,990,508 encoded characters. Maximum 20,000,000 pixels, each dimension at most 16,383. Converted to WebP without resizing or cropping. Requires rights to use the material for advertising.")
  @maxLength(6990508)
  base64EncodedImage: string;
}
model UploadImageResponse {
  @statusCode statusCode: 201;
  @body body: UploadedImage;
}
model ListImagesResponse {
  @statusCode statusCode: 200;
  @body body: {
    images: UploadedImage[];
    @doc("Pass this opaque value as cursor to fetch older images. Null when there are no more images.")
    nextCursor: string | null;
  };
}
model GetImageResponse {
  @statusCode statusCode: 200;
  @header contentType: "image/webp";
  @header cacheControl: "private, no-store";
  @body body: bytes;
}
model DeleteImageResponse {
  @statusCode statusCode: 204;
}

interface ImageOperations {
  @route("/images/{imageIdentifier}")
  @useAuth(SessionCookieAuth)
  @delete
  @doc("Delete an image in the effective corporation Account. Requires active direct membership, active Advertisement Principal and fresh image_delete permission (initially Administrator only, not Owners/Default alone). Foreign or absent images return 404; insufficient permission returns 403. If an advertisement or advertisement request references the image as its desktop or mobile image, returns 409 without deleting the image. After DB commit the image is unavailable from listing and preview. WebP deletion is attempted after commit; storage failure is reported and the API still returns 204.")
  deleteImage(@path imageIdentifier: Uuid): DeleteImageResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | ConflictProblemResponse | UnprocessableEntityProblemResponse | CsrfTokenMismatchProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;

  @route("/images")
  @useAuth(SessionCookieAuth)
  @post
  @doc("Upload one new owned image. Requires active direct corporation membership, active Advertisement Principal and image_upload. Account and uploader are resolved by the server. Administrator alone initially receives image grants; Owners/Default alone cannot upload. Registration does not request ad publication or review. Storage/DB failures clean up the upload and roll back persistence.")
  uploadImage(@body body: UploadImageRequest): UploadImageResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | UnprocessableEntityProblemResponse | CsrfTokenMismatchProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;

  @route("/images")
  @useAuth(SessionCookieAuth)
  @get
  @doc("List the current corporation's images by uploadedAt and then imageIdentifier, both descending. Includes uploads by other members of the same corporation. Each request requires image_read permission and active account membership.")
  listImages(
    @doc("Omit for the first page. For subsequent pages, use the nextCursor from the preceding response.")
    @query @maxLength(2048) cursor?: string | null,
    @doc("Maximum number of images to return. Defaults to 20.")
    @query @minValue(1) @maxValue(100) perPage?: int32 | null,
  ): ListImagesResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | UnprocessableEntityProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;

  @route("/images/{imageIdentifier}")
  @useAuth(SessionCookieAuth)
  @get
  @doc("Return private WebP bytes only after fresh image_read authorization in the effective Account. Foreign or missing image identifiers return 404. No public URL, signed URL or cached shared response is issued.")
  getImage(@path imageIdentifier: Uuid): GetImageResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | UnprocessableEntityProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;
}

model CreateAdvertisementRequest {
  wikiIdentifier: Uuid;
  imageIdentifier: Uuid;
  mobileImageIdentifier: Uuid;
  @doc("HTTP(S) destination URL without user information. Stored only; never fetched by this operation.")
  @format("uri") destinationUrl: string;
  @doc("Cost per click in USD cents.")
  @minValue(20) @maxValue(9223372036854775807) cpc: int64;
  @doc("Budget for this contract period in USD cents; must be at least CPC.")
  @minValue(20) @maxValue(9223372036854775807) budget: int64;
  @doc("RFC 3339 timestamp to seconds, with Z or a numeric offset. Calendar-month validation uses UTC after normalization.")
  startsAt: utcDateTime;
  @doc("Exclusive end, strictly after startsAt and at most one calendar month later in UTC, clamped to the last day of the next month. Fractional seconds are not accepted.")
  endsAt: utcDateTime;
  autoRenew: boolean;
}
@doc("All editable fields are required. Advertisement identifier, owning Account and target Wiki are immutable and are not accepted in the body.")
model UpdateAdvertisementRequest is OmitProperties<CreateAdvertisementRequest, "wikiIdentifier">;
model UpdateAdvertisementResponse {
  @statusCode statusCode: 200;
  @body body: {
    advertisementIdentifier: Uuid;
    wikiIdentifier: Uuid;
    ...UpdateAdvertisementRequest;
    status: "unpublished";
  };
}
model CreateAdvertisementResponse {
  @statusCode statusCode: 201;
  @body body: { advertisementIdentifier: Uuid; };
}
model AdvertisementSummary {
  advertisementIdentifier: Uuid;
  wikiIdentifier: Uuid;
  @doc("Display name of the selected Wiki, or null if no name is available.")
  wikiName: string | null;
  imageIdentifier: Uuid;
  @doc("Relative URL of the corporation-scoped desktop image preview API; requires image_read permission separately.")
  imageUrl: string;
  mobileImageIdentifier: Uuid;
  @doc("Relative URL of the corporation-scoped mobile image preview API; requires image_read permission separately.")
  mobileImageUrl: string;
  @doc("Cost per click in USD cents.")
  @minValue(20) @maxValue(9223372036854775807) cpc: int64;
  @doc("Budget for the contract period in USD cents.")
  @minValue(20) @maxValue(9223372036854775807) budget: int64;
  startsAt: utcDateTime;
  @doc("Exclusive end of the contract period.")
  endsAt: utcDateTime;
  status: "unpublished" | "active" | "stopped";
}
model AdvertisementDetail extends AdvertisementSummary {
  @doc("Stored HTTP(S) destination URL; this read does not fetch the URL.")
  @format("uri") destinationUrl: string;
  autoRenew: boolean;
}
model GetAdvertisementResponse {
  @statusCode statusCode: 200;
  @body body: AdvertisementDetail;
}
model ListAdvertisementsResponse {
  @statusCode statusCode: 200;
  @body body: {
    advertisements: AdvertisementSummary[];
    nextCursor: string | null;
  };
}
model DeleteAdvertisementResponse {
  @statusCode statusCode: 204;
}
interface AdvertisementOperations {
  @route("/advertisements/{advertisementIdentifier}")
  @useAuth(SessionCookieAuth)
  @delete
  @doc("Delete an unpublished advertisement with no request references in the server-resolved corporation Account. Requires active direct membership, active Advertisement Principal and fresh advertisement_delete permission (initially Administrator only). Does not require advertisement_read or image_delete. Returns 204 with no body; permission failure returns 403 before target lookup; absent or foreign advertisements return 404; active/stopped advertisements or references from any request status return 409. Deletes only the advertisement record, preserving desktop/mobile image materials and all request history. The deleted advertisement disappears from listing and detail. Existing request foreign keys remain restrictive.")
  deleteAdvertisement(@path advertisementIdentifier: Uuid): DeleteAdvertisementResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | ConflictProblemResponse | UnprocessableEntityProblemResponse | CsrfTokenMismatchProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;

  @route("/advertisements/{advertisementIdentifier}")
  @useAuth(SessionCookieAuth)
  @patch
  @doc("Directly update only an unpublished advertisement without any pending review request in the server-resolved corporation Account. Requires active direct membership, active Advertisement Principal and fresh advertisement_update permission (initially Administrator only). Does not require advertisement_read, advertisement_create or image_read. All editable fields are required and validated together using creation constraints, including corporation ownership of both images, HTTP(S) URL, USD-cent CPC/budget and a valid UTC contract period. A changed start time cannot be in the past; an existing past start time can be retained when editing other fields. Preserves identifier, Account, Wiki and unpublished status; creates no review request. Returns the updated advertisement. Permission failure returns 403; missing/foreign advertisement or image returns 404; active/stopped advertisements or pending review return 409; invalid input returns 422.")
  updateAdvertisement(@path advertisementIdentifier: Uuid, @body body: UpdateAdvertisementRequest): UpdateAdvertisementResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | ConflictProblemResponse | UnprocessableEntityProblemResponse | CsrfTokenMismatchProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;

  @route("/advertisements/{advertisementIdentifier}")
  @useAuth(SessionCookieAuth)
  @get
  @doc("Return saved settings of an advertisement in the server-resolved corporation Account, including unpublished, active and stopped advertisements. Requires active direct Account membership, active Advertisement Principal and fresh advertisement_read permission, shared with listing (initially Administrator only). No Account or Principal input is accepted. Insufficient permission returns 403 before looking up the advertisement; absent or foreign advertisements return 404. An unenrolled Principal returns 404 at context resolution. The selected Wiki is identified by wikiIdentifier and displayed using wikiName. Amounts are USD cents. imageUrl refers to the existing corporation-scoped image API and requires image_read separately. Does not include review history or delivery statistics.")
  getAdvertisement(@path advertisementIdentifier: Uuid): GetAdvertisementResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | UnprocessableEntityProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;

  @route("/advertisements")
  @useAuth(SessionCookieAuth)
  @get
  @doc("List only the selected corporation's advertisements, including unpublished, active and stopped, in advertisementIdentifier descending order. Requires active direct membership of the server-resolved Account, active Advertisement Principal and fresh advertisement_read permission (initially Administrator only). Uses the common advertisement_read Action on advertisement resources for list/detail authorization. An unenrolled Advertisement Principal returns 404 at context resolution. Account/Principal input cannot change the selection. Returns an empty advertisements array and null nextCursor when empty. Missing read permission returns 403. Amounts are USD cents; imageUrl uses the existing corporation-scoped preview API. No destination URL, review history or delivery statistics are returned.")
  listAdvertisements(
    @doc("Omit for the first page, otherwise use the preceding nextCursor.")
    @query @maxLength(2048) cursor?: string | null,
    @doc("Maximum number of advertisements to return; defaults to 10.")
    @query @minValue(1) @maxValue(100) perPage?: int32 | null,
  ): ListAdvertisementsResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | UnprocessableEntityProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;

  @route("/advertisements")
  @useAuth(SessionCookieAuth)
  @post
  @doc("Create an unpublished advertisement, not a request or delivery. Requires active direct membership of the selected corporation Account, active Advertisement Principal and fresh advertisement_create permission (initially Administrator only). Account and actor are resolved by the server. Wiki must exist. imageIdentifier is the desktop image and mobileImageIdentifier is the mobile image. Both fields are required. Both images must belong to the corporation. The start time cannot be in the past. A missing or foreign image or a missing Wiki returns 404; permission failure returns 403; invalid URL, USD-cent amounts or period return 422. Stop/resume cannot activate an unpublished advertisement. Existing approved advertisements retain their active/stopped behavior. Submission and initial publication are out of scope.")
  createAdvertisement(@body body: CreateAdvertisementRequest): CreateAdvertisementResponse | UnauthorizedProblemResponse | ForbiddenProblemResponse | NotFoundProblemResponse | UnprocessableEntityProblemResponse | CsrfTokenMismatchProblemResponse | TooManyRequestsProblemResponse | InternalServerErrorProblemResponse | ServiceUnavailableProblemResponse;
}
