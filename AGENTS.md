# AGENTS.md — Ascanio Publishing Platform

Engineering instructions for Codex and other coding agents working in this repository. Read this file and [README.md](README.md) before planning or editing.

## 1. Product and current scope

Ascanio is an independent, greenfield music SaaS for organizations and professionals. It supports labels, publishers, management businesses, independent artists, producers, writers, DJs and hybrid operations.

Build industry concepts and configurable workflows. Never hardcode customer names, make all tenants labels or fork the core for a customer.

The repository contains the Laravel 12 / Vue scaffold, Fortify, local PostgreSQL/Redis, F1 IdentityAccess, F2 workspace governance, F3 team invitations and F4 technical Foundation closure: minimal identities, workspaces, memberships, scoped queries/policies, roles for existing capabilities, bounded delegation, membership states, MFA-confirmed ownership transfer, expiring single-use team invitations with authority revalidation, encrypted queued mail and audit. Shared Redis workers clear tenant context across success/failure, account mail is encrypted and dispatched after commit, and existing account/settings messages are Spanish. Runtime audit privileges are tested with a restricted PostgreSQL login; production separation and Kroma remain unverified. P1 adds provisional tenant-local counterpart records, declared identifiers/activities, private field projection and immutable revisions; it never links accounts/global identities by matching. D1 adds a private local Documents core with immutable original versions, quarantine, checksums, scoped authenticated downloads and revalidated scan jobs. Real uploads remain disabled pending O1; default capacity/scanner adapters fail closed and only isolated tests use synthetic adapters. G1 adds typed DocumentVersion invitations/grants, current source authority, bounded recipient projections and a separate shared-documents portal without membership. Musical modules and operational Foundation readiness remain targets. See [F1 delivery](docs/implementation/f1-workspace-foundation.md), [F2 delivery](docs/implementation/f2-workspace-governance.md), [F3 delivery](docs/implementation/f3-team-invitations.md) and [F4 delivery](docs/implementation/f4-foundation-readiness.md) for implemented boundaries. See [P1 delivery](docs/implementation/p1-tenant-parties.md) and [D1 delivery](docs/implementation/d1-private-documents.md) for current boundaries; [G1 delivery](docs/implementation/g1-document-collaboration.md) records collaboration boundaries. [O1](docs/operations/documents-readiness.md) remains operationally pending. The [operational guide](docs/operations/foundation-readiness.md) records pending hosting/recovery gates. Report only checks actually executed.

The public institutional website replicates the ascaniopub.com reference using local original assets, as recorded in [ADR 0002](docs/adr/0002-public-institutional-site.md) and the [capture inventory](docs/references/ascaniopub/README.md). **ADR 0003 supersedes the earlier purchase-retention decision and public-first sequencing:** the user accepted the visual presentation for this stage, does not want to retain/integrate the existing purchase flow, and explicitly resumed the musical core at C1. Product/shop/hosting-plan pages are visual references only; remove purchase/cart/commercial-account actions rather than adding commerce. No WordPress integration, customer/order migration, cart/payments or purchases are in scope. The existing production site remains untouched until an explicitly authorized operation. PUB2/PUB3, editorial/SEO acceptance and publication are deferred, not prerequisites for C1. Public brand/content is distinct from authenticated participants; no tenant props or HTML. Public HTML stays trusted, versioned and allowlisted. PUB1.1–PUB1.5 are integrated through PRs #14–#16, main b8257d3, including the Inertia retained-props regression, full auth-to-public navigation and keyboard corrections. Historical delivery notes retain their original scope; [ADR 0003](docs/adr/0003-public-visual-scope-and-core-priority.md) is the current decision.

C1 introduces draft Work/composition records and local credits, immutable revisions, optimistic version checks, typed Work invitations/grants and a separate shared-works portal. It is integrated through PR #17, main d8e5fec. C2 adds metadata-only Recording drafts, N:M Work links, recording credits and local ArtistProfiles with declared members; it is integrated through PR #18, main a6d82f2. Grants explicitly distinguish summary, full credit/member disclosure and membership-dependent editor access. Sharing a profile never opens recordings or linked works; credits create no rights/shares, account links or application authority. See [C1 delivery](docs/implementation/c1-works.md) and [C2 delivery](docs/implementation/c2-recordings-artists.md). C3 adds draft Releases with ordered, repeatable Recording occurrences, captured titles, immutable revisions and typed summary/tracklist/editor grants. It is integrated through PR #19, main a087f7f; sharing a release never opens its recordings or their linked resources. See [C3 delivery](docs/implementation/c3-releases.md). P2 adds private draft relationships/affiliations, captured names, declared authority/scope/intervals and exact DocumentVersion evidence per immutable revision. Its evidence set is sealed transactionally; private Parties access never grants catalog or document access, and a declaration never certifies legal representation or links accounts. It is integrated through PR #20, main 9b131a9; see [P2 delivery](docs/implementation/p2-representation-affiliations.md). The remaining Rights profiles, contracts and registration remain later milestones. O0/O1 and real file/audio uploads remain pending.

[ADR 0004](docs/adr/0004-first-composition-ownership-profile.md) defines the first Rights profile, [R1-A](docs/implementation/r1-composition-ownership.md): general composition ownership over the whole work (100% base), explicit territories/intervals, documented internal confirmation and separate activation, without a signature requirement by default. A reviewer/activator must differ from every preparer/editor of that version and use current capabilities plus fresh MFA. Source-specific unmet prerequisites still block activation. [R1-A.1](docs/implementation/r1-a1-ownership-drafts.md) implements private composition-ownership drafts, exact NUMERIC percentages, explicit canonical territories/date intervals, immutable revisions/holder and evidence sets, captured provenance and tenant capabilities. R1-A.1 is integrated through PR #22, main 4f25a44. [R1-A.2](docs/implementation/r1-a2-review-activation.md) implements observations, internal confirmation and separate activation with distinct preparers/reviewers, fresh MFA, exact available evidence, explicit source conditions, frozen workflow and overlap guards; it is integrated through PR #23, main a681539, with CI PHP 8.3/8.4 approved (313 tests / 6156 assertions). Operational enablement remains pending O0/O1. Corrections create a linked draft and never truncate or retire an effective interval automatically. The first R1-A profile is technically closed with its checks/UI; the full R1 retains its other profiles. Work grants never expose Rights. The other R1 profiles, R2/R3 and legal verification remain future scope. Do not mark the entire R1 complete after delivering this first case.

[ADR 0005](docs/adr/0005-master-ownership-profile.md) defines the next profile, [R1-B](docs/implementation/r1-master-ownership.md): general ownership of a concrete Recording/master over its whole 100% base, explicit territories/intervals, exact evidence, distinct reviewer and separate confirmation/activation with fresh MFA. Signature is not mandatory by default; source-specific requirements still block. [R1-B.1](docs/implementation/r1-b1-master-ownership-drafts.md) implements private typed Recording ownership drafts, captured Recording revision/title, exact percentages, explicit scope, immutable holder/evidence/requirement sets, optimistic edits and separate tenant capabilities; it is integrated through PR #25, main 7c8f296, with CI PHP 8.3/8.4 approved (331 tests / 6790 assertions). [R1-B.2](docs/implementation/r1-b2-master-review-activation.md) implements independent documentary review, confirmation and separate activation with fresh MFA, exact available evidence, immutable workflow and Recording-specific overlap guards; it is integrated through PR #26, main 081d2d7, with CI PHP 8.3/8.4 approved (350 tests / 7105 assertions). Operational enablement remains pending O0/O1. Corrections preserve the frozen Recording provenance and never retire an active interval automatically. Technical completion of this master profile does not complete all R1. Recording credits, Work links, Release occurrences and existing catalog grants never create or expose master ownership. Do not infer composition shares, income splits or CWR mappings from this profile.

[ADR 0006](docs/adr/0006-composition-administration-profile.md) is adopted by the user on 8 December 2026: one administrator and one mandant/exact positive activated ownership interest, general administration, explicit percentages over that interest including partial mandates, independent documentary review with fresh MFA and separate confirmation/activation. Signature is not required by default, but source-specific requirements remain blocking. Any second activated mandate overlapping the same exact interest, territory and interval is blocked, even 50% + 50%; distinct mandants are separate. [R1-C.1](docs/implementation/r1-c1-composition-administration-drafts.md) is integrated through PR #28, main 155b715, with CI PHP 8.3/8.4 approved (367 tests / 7608 assertions). Its typed source, immutable revisions and exact read-only whole-work equivalent preserve ownership. [R1-C.2](docs/implementation/r1-c2-administration-review-activation.md) adds documentary observations/confirmation, separate activation, current source/evidence checks, frozen workflow and linked corrections without retiring an active mandate. It passed local regression (387 tests / 7900 assertions) and isolated browser QA; its PR awaits PHP 8.3/8.4 CI/review, not yet integrated or operationally enabled. Work grants, P2 and counterpart names never confer administration access. The complete R1 and other profiles remain future scope; operational enablement and real uploads remain pending O0/O1.

The current task boundary is architecture/documentation unless the user explicitly requests implementation. For an implementation task, work on the requested milestone only. The first implementation milestone is the Laravel/Vue scaffold and IdentityAccess foundation; not contracts, royalties or a full 360º product.

README is the architecture/domain baseline, this file is the engineering contract, and an issue/task supplies acceptance criteria. Direct user instructions take precedence. Future ADRs must explicitly state which decisions they supersede. Do not invent missing `docs/` files or claim to have read them.

Execution is detailed in [docs/implementation-plan.md](docs/implementation-plan.md). Read its current delivery and [ADR 0001](docs/adr/0001-implementation-sequencing.md) before implementing: Foundation establishes membership-based access; typed resource grants are added with real document/catalog/split/contract targets. Documents starts before Rights needs evidence. This changes delivery sequencing, not module ownership, tenant isolation or authorization requirements. A plan is not authorization to implement all milestones.

## 2. Stack and structure

Target stack: PHP 8.3+, Laravel 12, PostgreSQL, Redis, Laravel queues, private local storage on the acquired Kroma server, Vue 3, TypeScript, Vite and Inertia. Production files remain on Kroma; S3 or another paid storage provider is not part of the MVP.

Use secure session/cookie authentication and Fortify for the first web application. Add Sanctum for an actual internal API consumer; do not add JWT or require the Inertia web to call itself through HTTP.

Use a modular monolith. Initial modules are IdentityAccess, Parties, Catalog, Rights, Documents, Contracts and Registration. No microservices, Kafka, distributed event bus, event sourcing or speculative platform framework.

Target `app/Modules/{Module}` with Models, Actions, Policies, Queries, Data, Events and Jobs only when needed. Keep Laravel framework integration conventional. `app/Models/User.php` may remain where the scaffold expects it. Register modular policies explicitly if autodiscovery does not resolve them.

Modules own their mutations. Cross-module reads use concrete query contracts/DTOs where useful. Avoid generic repositories for every Eloquent model and giant “MusicService” classes. Documents must not depend on Contracts; consumers own their document links.

Controllers validate, authorize, call actions and return responses. Business invariants do not live in Vue, controllers, middleware or vendor adapters.

Before installing dependencies, verify compatibility/support and pin lockfiles. Do not silently upgrade Laravel, use “latest”, switch databases or add a framework. Clarify an actual incompatibility with evidence; continue unaffected work.

## 3. Domain vocabulary and identity

- `User` is a global authentication account, not artist, writer, legal party or beneficiary.
- `Party` is minimal global identity; Person and Organization are subtypes. Global identity is not a searchable shared private directory.
- `Tenant` is an operational workspace/custody boundary, not copyright ownership.
- `Membership` joins User and Tenant with status and tenant-specific roles.
- `TenantParty` is the private local counterpart profile, optionally linked to a global Party.
- ArtistProfile represents a solo artist, group or project; it may link multiple TenantParties.
- Manager is a scoped representation relationship. Producer, writer, composer, DJ and performer are contextual credits/professional roles, not extra User subclasses or identities.
- Contributor/interested party is a Party in a resource relationship, not another duplicate people table.
- `Work` is the composition. Do not create separate Work and Composition aggregates holding the same information.
- `Recording` is a specific recording/master asset. Work–Recording is N:M.
- `Release` groups ordered recording occurrences. Recording–Release is N:M.
- Credit, authorship, legal ownership, administration, collection, economic beneficiary and application access are distinct.

Reuse identity through verified links, not through automatic cross-tenant lookup by name/email/IPI. Unknown counterparts remain provisional TenantParties until claimed. Verify the intended invitation and logged-in recipient before linking an existing account. Account control is not proof of legal identity or ownership.

Do not store banks, tax data, contracts or business notes on global Users/Parties. Private fields remain tenant-local; explicit sharing records consent, origin and snapshot. Do not propagate profile edits into historical documents.

## 4. Tenant isolation: required

Initial architecture is a shared PostgreSQL database/schema with mandatory `tenant_id` for private entities and all their pivots.

Global exceptions are explicitly listed in README: users, minimal party identities/subtypes, tenants themselves, permission/reference catalogs and platform role assignments. A tenant's own `id` is its boundary. Do not add `tenant_id` blindly to globals or omit it from child rows.

For every tenant-scoped operation:

1. Resolve an explicit authorized workspace or bounded collaboration context.
2. Fail closed if context is absent, inconsistent or revoked.
3. Derive tenant server-side; never trust client body/header IDs.
4. Scope queries and route binding before retrieving private data.
5. Validate foreign keys against the same tenant.
6. Authorize the action and resource, including field projection.
7. Scope search, lists, counts, pagination, downloads and exports too.
8. Include tenant in cache, lock, storage and job namespaces.
9. Clear worker/request context; no fallback to “first tenant”.

Use composite foreign keys `(tenant_id, parent_id)` with `UNIQUE(tenant_id, id)` on private parents. UUIDs and storage prefixes are not authorization.

Do not use `withoutGlobalScopes`, raw SQL or a privileged connection to bypass tenant boundaries. Any deliberately global administrative query must have a narrow, documented purpose and test.

RLS is not currently implemented or assumed. If explicitly adopted, test runtime connection roles, transaction-local context, pool cleanup and workers. Runtime must not own tables or have superuser/`BYPASSRLS` privileges; migration role is separate. RLS does not replace resource policies.

## 5. Access: membership, capability, resource and state

Use tenant-scoped RBAC, granular capabilities, resource scopes and Laravel policies. Roles are bundles, not business truth. No `users.role`, global business roles or scattered checks such as `hasRole('artist')`.

Each role assignment declares tenant-wide or assigned-resource scope. A capability alone does not grant access to all resources.

Representation/participation alone grants no access. A manager also needs delegated application authority. Scope delegated artist access to approved relations/resources, not every release containing a similar artist name.

External participants may have resource grants without full membership. Grants specify user, capability, typed resource/version, projection, expiry, revocation and provenance. Use checked typed FKs as specified in README, not arbitrary resource IDs from the client.

Policies require account/context validity, action capability, resource scope and applicable state/MFA conditions. Hard denials prevail. Apply the same predicates to queries and serializers; hiding UI controls is insufficient.

Default participant view is their own participation and authorized documents. Complete split disclosure requires an explicit grant. Every signer may review the complete exact document they are asked to sign, without receiving unrelated contracts, banks or catalog records.

`contracts.sign` is not an admin permission to impersonate participants. Signing requires the intended contract party/recipient and verified representative authority.

Tenant owner governs the workspace; legal ownership is elsewhere. Owners must not sign for all parties, bypass version immutability or acquire musical rights automatically.

Platform administration has no universal catalog bypass. No SuperAdmin `Gate::before` returning true for tenant business data. Support access must be explicit, bounded, expiring and audited.

Role administration cannot escalate beyond the actor's delegable capabilities. Protect ownership transfer and removal of the final active owner transactionally. Membership/grant revocation invalidates relevant cache/sessions and its dependent access paths.

## 6. Invitations and cross-organization collaboration

Tokens are random, hashed at rest, expiring, revocable and single-use for acceptance. Bind them to tenant, recipient, purpose and exact resource/version. Enforce atomic consumption and rate limits.

Support both existing accounts and new verified accounts. Never reject an existing user merely because they already participate elsewhere, and never attach all matching email participants across tenants.

The token is not a permanent login credential or sufficient signature evidence. Invite acceptance creates only the authorized membership or bounded grants.

MVP uses one custodial tenant per resource. An external organization's individual representatives collaborate in that context. A Party or organization relationship does not automatically grant access to all its members.

Local copies of the same work in different tenants remain independent, with explicit source/snapshot links. Matching identifiers do not merge rights or grant visibility.

Do not implement global shared catalogs, coediting across workspaces or bidirectional syncing without a new domain decision. Do not “solve collaboration” by removing isolation.

## 7. Rights and split invariants

`tenant_id` records custody, not legal title. Composition and master rights are separate. Authorship, copyright ownership, publishing administration, collection and revenue participation are also separate.

Every percentage has an explicit purpose, base, right type, territorial scope and effective interval. A share of a share is not a share of the whole work. Administration must reference the administered interest/mandant; do not add it as duplicate ownership.

PR/MR/SR must remain distinguishable. Never impose Dilo's writer/publisher/mechanical pools as universal rules or infer registration shares from a simple author split.

Use decimal/fixed-point arithmetic and PostgreSQL `NUMERIC(9,6)` for internal percentages with range checks. Never float or implicit normalization. Contractual full allocations total exactly 100% for their declared base/scope. Partial/incomplete claims can be drafts, not silently completed agreements.

Validate totals and activation in a transaction with aggregate locking. Test concurrent submissions; per-row CHECK constraints cannot enforce aggregate totals.

SplitSet holds scope; SplitVersion freezes payload and participants. Published/accepted/signature-pending versions are immutable. Changes create a new version. Signing v1 cannot approve v2. Creating a draft replacement cannot archive the effective version prematurely.

Effective intervals cannot overlap for equivalent rights/territory/base. Preserve conflicts and disputes instead of resolving them by the last write. Keep signed evidence and historic calculation inputs.

Separate the contractual split from authoritative rights records as explained in README. Do not keep two independently editable current percentages for the same legal interest.

Future financial modules use Money with currency, deterministic rounding, import traceability and calculation snapshots. Royalties, recoupment, payouts and general accounting are separate domains and are not part of the initial MVP.

## 8. Contracts, signature and private documents

Generate from structured data with a versioned tenant template and frozen input snapshot. Templates declare type, language and jurisdiction. Initial contract delivery covers composition/master split sheets; additional forms need explicit scope and reviewed content.

No hardcoded legal text in controllers or claims that generic templates establish legal validity. Signature provider/method is pending; do not simulate a production provider or certify a checkbox/drawing.

A contract version links exact SplitVersions, parties and signing requests. Frozen/signature-pending/signed payloads and files cannot be overwritten. Store original, signed output and evidence separately with checksums and provider IDs.

Signing completes evidence; activation separately checks contractual prerequisites. No automatic copyright transfer merely from a provider callback.

Validate webhook authenticity, event ID deduplication, tenant mapping from known provider IDs and legal state transitions. No trust in incoming `tenant_id`. Retries and reordered callbacks must not duplicate or corrupt effects.

Use Laravel's local filesystem in production and development. Private files live outside every public document root on the Kroma account, under the configured private storage root. Keep paths relative through the Storage API and tenant-namespaced. Persist storage across releases; never symlink private storage into public/public_html. Public local storage is only for deliberately published assets.

Authorize every private download independently of metadata visibility through an authenticated endpoint that rechecks tenant/resource access. A signed URL alone is not sufficient authorization. Never introduce S3, cloud adapters/credentials or paid external storage as a requirement. Unused scaffold cloud examples are not product dependencies.

Verify file type, size and malware status. Do not expose private uploads through `public`, symlinks or a public CDN. Keep retention/evidence rules explicit; soft-delete is not authority to purge signed records.

## 9. Readiness, Registration Center and CWR

Readiness is destination/process-specific with a versioned rule profile, checks and blockers. A progress percentage does not override blockers. Recompute after relevant metadata/rights changes; preserve the assessment used by an export.

Work registration must support unrecorded compositions. Do not universally require ISRC, UPC, ISWC or prior registration before initial registration. Apply documented recipient requirements.

Exported, submitted, acknowledged and accepted are distinct states. Sending/acceptance requires evidence; MVP may track it manually with audit. Export generation is not registration success.

CWR belongs to Registration, with mapper/validator/generator boundaries and deterministic immutable inputs. It concerns compositions, not master distribution or royalty statement parsing.

Select the receiver/version/profile before coding fields or record support. Use official specifications and receiver requirements; do not guess positions, lengths, encodings, extensions, ownership/collection mapping or supported cases. Unsupported data must fail explicitly.

Tests cover byte lengths, encoding, headers/group trailers/transmission trailers, counts, controlled/non-controlled parties, territories, shares, required fields and deterministic output. Use approved synthetic fixtures and an independent validator/receiver review. Never claim external acceptance based only on tests.

SFTP, automatic ACK parsing and additional receiver profiles are later iterations unless requested.

## 10. Events, jobs, integrations and audit

Keep critical invariants synchronous and transactional. Dispatch events/notifications after commit. Queue slow/retryable mail, generation, import and export operations.

Every job carries explicit tenant, requester and resource/version IDs; establish/clear context and recheck current authority for delegated actions. Do not serialize a broad permission snapshot as permanent authority.

Use adapters for external providers; no vendor SDK calls spread through domain/controller code. Add inbox/outbox only for a concrete reliability requirement, not an infrastructure framework.

Retries, acceptance, webhooks, imports and activation are idempotent. Record failures and actionable retry state; do not swallow exceptions.

Audit sensitive mutations/access with actor, tenant, action, version, UTC time and redacted changes. Runtime cannot rewrite audit history. Do not claim absolute tamper-proofness against infrastructure administrators or log secrets/complete sensitive documents.

Use synthetic data in development/staging/fixtures. Real data migrations need mapping, preview, consent, provenance and explicit scope. AI features are later; they must use the same authorized tools, without bypasses or authority over rights.

## 11. Database and security

Use migrations for schema changes; preserve executed/shared migration history. Add constraints/indexes and forward data migrations as needed. Production changes are not implied by local feature work.

Prefer UUID internal identifiers and strings for ISRC/ISWC/IPI/UPC. Optional identifiers may be null in drafts. No invented production identifiers or global uniqueness rule that leaks another tenant's private record.

Maintain CSRF, escaping, safe redirects, server-side input allowlists, session protections, rate limits, secret management and least privilege. Ignore client-provided tenant/owner/grantee fields unless explicitly validated.

Do not weaken controls to get a test passing. Do not put sensitive data into Inertia shared props, errors, analytics or Git. Prepare localization (Spanish first, English/Portuguese extensible), UTC timestamps and tenant/user timezone display.

Kroma/cPanel is the fixed production hosting and storage target under the current budget. Its software capabilities, data location and persistent-worker permissions are unverified; do not infer Redis, PostgreSQL, Docker or root access from cPanel/SSH. Inspect compatibility before deployment-dependent implementation. If a requirement cannot run there, document internal alternatives and impact before changing the stack; do not purchase/add external hosting or services implicitly.

Respect the account disk quota shared with existing sites/mail. Check current cPanel quota and app usage rather than relying only on filesystem free space. Define upload limits, reserves, log/temp retention and capacity checks before enabling uploads. Preserve signed evidence and existing projects; do not purge them to make space. Local backups must stay private, fit defined retention and be restorable. The user may download authorized backup copies without a paid storage service.

## 12. Verification and Definition of Done

Behavior tests are required for tenant access, identity claims, permissions, versioned rights, signatures and CWR. Use PostgreSQL for DB isolation/constraints, not SQLite as sole proof.

Cover relevant cases:

- Tenant A cannot read, mutate, search/count, export or download Tenant B private data.
- Same User has different memberships and changes workspace without stale permissions.
- External participant has only authorized resource/field/version access.
- Expired/replayed invitation, wrong recipient and revoked grants/memberships fail.
- Owner/role administrator cannot escalate or sign as another party.
- Decimal boundaries, partial bases, invalid totals, concurrent version creation and immutable signed history.
- Composition without recording, partial administration and different operational tenant types.
- Jobs clear context; callbacks deduplicate and handle reordered/retried delivery.
- Documents remain private; stale readiness does not authorize a changed export.
- CWR fixtures match the selected official profile; export is not acceptance.

Once scaffold exists, run actual repository commands for tests, Pint, lint, typecheck and build. Expected tools include `php artisan test` and `./vendor/bin/pint --test`; npm script names must come from `package.json`. Use the actual repository scripts.

Documentation-only changes need consistency, local-link/Markdown review and `git diff --check`; application checks are required for scaffold or code changes.

A task is done when requested scope and acceptance criteria are met, isolation and authorization are verified, invariants/migrations are correct, relevant checks are executed, docs reflect behavior and material limits are reported. Do not claim tests passed without running them.

## 13. Git and delivery

Use the existing `main` as current review base, short `feat/`, `fix/` or `docs/` branches and focused PRs. `develop` is a possible future integration branch, not an existing requirement until configured. There is no automatic production deployment currently.

Use Conventional Commits. Do not force-push shared history, overwrite concurrent changes, commit real client data or merge/deploy implicitly. Before remote changes verify base/head and scope.

Work locally/test by default. Production deployments, database access/migrations, data edits and credential rotation require a specific user instruction and an intentionally configured environment. Staging follows configured CI/CD.

After work report concrete behavior/docs changed, important files, checks actually executed, assumptions, migration impact and remaining blockers. Link the PR or final files; keep the report concise.

## 14. Reference-code reuse

Dilo Records may be consulted only as an optional technical reference:

- Repository: [san7imo/dilo-deploy](https://github.com/san7imo/dilo-deploy).
- Team-local path: `/home/san7imo/Escritorio/Proyectos/dilo-deploy`. Check availability; do not pretend it is mounted in every agent environment.

Never introduce a runtime dependency on that application, import its DB wholesale, make it the default seed tenant or use its customer workflow as the product architecture.

Before reuse, inspect the source, remove branding/customer assumptions, adapt identity/tenancy/authorization, verify framework/types/storage/jobs compatibility and add relevant behavior tests. Record actual reused pieces in the PR.

Watch particularly for global Spatie roles/`teams=false`, User–Artist coupling, private attributes on User/Collaborator, float-based shares, universal split pools and email-based account association. These are reference decisions, not Ascanio invariants. Adopting Spatie later requires tenant-aware assignment/cache tests; package choice is not a substitute for policies.

Video references inform simple guided UX, not legal authority or backend architecture.

## 15. When to clarify and when to proceed

Proceed autonomously for reversible local decisions inside documented scope, including naming, small refactors, synthetic fixtures, docs fixes and tests. State reasonable assumptions; do not ask for routine implementation approval.

Clarify only when unresolved facts materially change the task's outcome:

- A change to tenant strategy, global visibility or cross-workspace coediting.
- Ambiguous identity claim/representative authority or disclosure of another party's private data.
- Missing contractual base, right type, territory, vigencia or activation rule.
- Signature provider/method, jurisdiction/template or CWR receiver/profile required by the current integration.
- Unsupported hosting that would require changing stack or security boundaries.
- A destructive/shared-history action or production operation without authorization.
- Scope conflicting with the agreed milestone or an existing accepted decision.

Complete independent authorized work while the specific question is pending. Do not invent legal/economic defaults or treat the entire roadmap as permission to implement every module.

