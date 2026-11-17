# Requirements scorecard - original document implementation

**Evidence-weighted score: 81/100. Not full acceptance or legal/operational certification.**

Updated 6 November 2026 at 08:54 Asia/Manila after the user authorized applying the DOCX audit findings. The original Activity 2.1/2.2 source has all 26 requirement IDs and 13 use cases mapped in REQUIREMENTS_CHECKLIST.md. This supersedes the earlier 72/100 audit: staff listing CRUD, protected manager administration, active customer/staff date filters, policy/privacy display and two-second idle availability refresh are now implemented.

All seven original DocumentRequirementsTest cases pass without changing their expectations. The complete run passes **240/240 backend tests** (1,213 assertions) and **19/19 frontend tests**. Existing current-behavior role tests were updated only where this explicitly authorized feature change altered permissions; new tests preserve customer/staff administration blocks and manager owner/peer privilege protection. Test pass rate is not requirement completion.

## Rubric (100 points)

For four-point functional rows: 4 = source behavior implemented and directly tested locally; 3 = substantial behavior with a material verification gap; 2 = material source mismatch or incomplete integration; 1 = minimal implementation; 0 = absent. Two-/three-point rows use full points only with direct acceptance evidence, intermediate points for demonstrated partial behavior and zero for absent/unverified external conditions. Live/operational requirements cannot receive full credit from mocked providers or localhost timings. Additional quality categories assess integration/test evidence separately. This is a transparent project rubric, not an externally issued rating.

| Category | Max | Awarded | Evidence / deduction |
| --- | ---: | ---: | --- |
| FR-01 listing CRUD by source actors | 4 | 4 | Source roles all pass listing CRUD; staff category API coverage added. |
| FR-02 date search | 4 | 4 | Unchanged customer/staff date-control acceptance tests and existing availability engine tests pass. |
| FR-03 displayed information | 4 | 4 | Name/rate/description/status/photo rendered; upload/details evidence. |
| FR-04 customer information | 4 | 4 | Required contact fields persisted/validated in tests. |
| FR-05 reservations | 4 | 4 | Local create/manage/history/concurrency behavior tested. |
| FR-06 automatic availability | 4 | 4 | Confirmation, cancellation, future dates and refresh tests. |
| FR-07 recorded payments | 4 | 4 | Four manual methods, verification, balances and duplicate checks. |
| FR-08 notifications | 4 | 2 | Queue/local/provider-contract tests; real delivery unverified. |
| FR-09 reports | 4 | 4 | Periods, availability, valid revenue and CSV verified locally. |
| FR-10 management login | 4 | 4 | Auth/session/hash/role tests. |
| FR-11 cancellation/rescheduling | 4 | 4 | Own-booking/policy/conflict tests. |
| FR-12 user administration | 4 | 4 | Owner/manager source acceptance passes; active forms and protected-role escalation checks pass. |
| OR-01 desktop/mobile browser | 2 | 2 | Earlier 34-view Chrome review with desktop/mobile screenshots. |
| OR-02 actual resort hardware/internet | 2 | 0 | Actual environment unavailable for validation. |
| OR-03 minimally trained staff usability | 2 | 1 | UI consistency; real staff acceptance unverified. |
| OR-04 maintainability | 2 | 1 | Framework/docs/tests; synchronized permissions, remaining dual-interface maintenance review. |
| PR-01 3?5 second page loads | 3 | 1 | Local HTTP bodies fast; full normal-network browser loads unmeasured. |
| PR-02 concurrent users | 3 | 1 | Eight-worker local read check and booking race; representative sessions untested. |
| PR-03 real-time availability | 3 | 1 | Two-second idle Blade inventory polling now includes public pages; Vue ten-second polling and actual cross-client latency remain gaps. |
| SR-01 credentials | 3 | 3 | Username/password, hash, inactive login and session tests. |
| SR-02 source role restrictions | 3 | 3 | Source-authorized roles and owner/manager protection verified through web and API boundaries. |
| SR-03 customer/payment protection | 3 | 2 | Private files/ownership/validation; production operations unverified. |
| SR-04 action audit | 3 | 3 | Persisted action/actor/subject records tested. |
| CP-01 English and/or Filipino | 2 | 2 | English UI satisfies the stated alternative. |
| CP-02 personal-data privacy | 2 | 1 | Active escaped privacy notice and safeguards; operational/legal review still missing. |
| CP-03 actual resort policies | 2 | 1 | Active settings display/deadline rules tested; actual approved resort policies still missing. |
| Use-case implementation | 3 | 2 | Actor CRUD/account/search gaps fixed; actual notifications and real-time acceptance remain partial. |
| Database integration | 4 | 2 | Real isolated SQLite tests/migrations; MySQL not verified. |
| API integration | 2 | 2 | Session/CSRF API request and workflow tests. |
| Backend testing | 3 | 3 | Complete 240/240 pass, 1,213 assertions, including all seven unchanged DOCX acceptance cases. |
| Frontend testing | 2 | 2 | 19/19 tests pass, including actual idle public availability refresh; production build passes. |
| Security testing | 1 | 1 | Authentication/privacy/denied-write boundaries tested. |
| UI testing | 2 | 1 | Prior screenshots/workflow evidence; incomplete active UI acceptance. |
| **Total** | **100** | **81** | **19 points remain unearned.** |


## Evidence checklist

- [x] All 26 original requirement IDs and all 13 use cases mapped.
- [x] FR-01/FR-02/FR-12 source acceptance gaps fixed and directly tested.
- [x] Source role permissions, manager escalation protection and local DB/API integration tested.
- [x] Complete backend suite green, including unchanged DOCX acceptance tests.
- [x] Frontend suite, public refresh behavior, production build and Blade compilation pass.
- [x] Configured privacy notice, terms and check-in/out/cancellation/rescheduling settings appear in active views.
- [ ] MySQL behavior/concurrency verified.
- [ ] Actual email/SMS acceptance/delivery and receiving accounts configured and verified.
- [ ] Resort hardware/network, representative concurrency, staff usability and cross-client update latency verified.
- [ ] Actual policy/privacy notice approved; operational retention and legal review completed.
- [ ] Exhaustive active-form browser/device/accessibility review completed.

Current checklist: **16 locally met IDs, 9 partial, 1 unverified**. Use cases: actor/search/CRUD/account gaps are fixed; live notifications and strict real-time availability remain partial. Combined automated pass rate: **259/259 = 100%**. Local SQLite tests do not certify MySQL or production readiness. See TEST_RESULTS.md for exact commands and limitations.

Email/SMS update (6 November 2026, 09:34): owner delivery management is connected and simulated HTTP transport tests pass. Real provider credentials and approved test recipients are still missing, so no additional FR-08 points are awarded.
