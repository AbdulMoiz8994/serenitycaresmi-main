# Serenity Cares LLC — Complete Headed Testing & Feature Dependency Protocol

**Document Version:** 1.0.0  
**Target Environment:** Headed Browser (Playwright / Chrome / Edge / Safari)  
**Applicability:** Full Admin Panel, Financial Hub, Scheduling/EVV, Compliance, and Management Modules  

---

## 1. System Feature Dependency Architecture

Before executing headed browser testing, the dependency hierarchy must be understood. Certain actions cannot be executed until preceding data and states are established:

```mermaid
flowchart TD
    Auth["1. Auth & 2FA<br/>(Super Admin / Admin / Staff / Caregiver)"] --> Org["2. Organization & Global Settings<br/>(NPI: 1679459770, Tax ID: 393517913)"]
    Org --> Employees["3. Caregivers & Staff<br/>(CHAMPS Provider ID, Pay Rates, Skills)"]
    Org --> Clients["4. Clients & Intake<br/>(Medicaid ID, Admission, Payer MI73/MI74)"]
    Clients --> Authz["5. Service Authorizations<br/>(Procedure G0151 / T1019, Max Hours)"]
    Employees & Authz --> Schedule["6. Scheduling & Shifts<br/>(Calendar, Overlap Checks, Recurrence)"]
    Schedule --> EVV["7. EVV Execution<br/>(Mobile Clock-in, GPS Geo-check, Tasks, Clock-out)"]
    EVV --> HHAX["8. HHAeXchange Export & Sync<br/>(Batch 4-001, Polling 4-002 -> Confirmed EVVMSID)"]
    EVV --> Billing["9. Billing & Claims<br/>(Unbilled Visits, 837P Claims, SIGMA Import)"]
    EVV --> Payroll["10. Payroll Desk<br/>(Timesheets, Rates, Approvals, Pay Stubs)"]
```

---

## 2. Module-by-Module Headed Testing Checklist

### Module 1: Authentication, 2FA & Session Security
| Screen / URL | Button / Input / Element | Dependency / Pre-requisite | Test Action | Expected Result | Pass/Fail |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `/signin` | `Email`, `Password`, `Remember Me` checkbox, `Sign In` button | User seeder or registered account exists | Enter valid email & password, click `Sign In` | Form submits, redirects to `/two-factor/verify` or `/two-factor/app` | [ ] |
| `/signin` | `Forgot Password?` link | Outbound SMTP configured | Click link, enter email, submit | Success flash message, reset email dispatched | [ ] |
| `/signin` | `Sign In` button (Negative Test) | None | Enter invalid password | Displays validation error "These credentials do not match our records." | [ ] |
| `/two-factor/verify` | `6-digit OTP code`, `Verify Code` button | Active session from `/signin`, OTP email sent | Enter correct code from mailbox/console | 2FA validated, user session established, redirect to `/dashboard` | [ ] |
| `/two-factor/verify` | `Resend Code` button | 60-second cooldown timer | Click after cooldown expires | Generates new code, displays "A new verification code has been sent." | [ ] |
| `/two-factor/app` | `Authenticator TOTP Input`, `Confirm` button | Authenticator app paired | Enter 6-digit TOTP from Google/Microsoft Authenticator | Validates, redirects to `/dashboard` | [ ] |
| Header / Sidebar | `Logout` button | Authenticated session | Click `Logout` | Session destroyed, cookies cleared, redirected to `/signin` | [ ] |

---

### Module 2: Executive Dashboard (`/dashboard`)
| Screen / URL | Button / Input / Element | Dependency / Pre-requisite | Test Action | Expected Result | Pass/Fail |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `/dashboard` | Metric Cards: `Active Clients`, `Caregivers on Duty`, `Unbilled Visits`, `Pending Approvals` | Seeded database with clients, shifts, and employees | Inspect numerical values | Metrics display correct database counts without loading errors | [ ] |
| `/dashboard` | `Location / Branch Switcher` (Top Bar) | Multi-location organization profile | Select alternative branch | Location context switches, page reloads with filtered branch data | [ ] |
| `/dashboard` | `Light / Dark Mode Toggle` (Sidebar bottom) | Alpine.js `$store.theme` | Click toggle switch | Theme switches instantly without page reload, preference saved in local storage | [ ] |
| `/dashboard` | `Quick Search` input (`Ctrl+K` or `/`) | Global search index | Type client name or employee name | Dropdown surfaces matches across clients, caregivers, and shifts | [ ] |
| `/dashboard` | `Book a Shift / Quick Schedule` CTA | Active clients and caregivers exist | Click button | Opens schedule modal with date and client pre-filled | [ ] |

---

### Module 3: Clients & Intake Management (`/clients`, `/intakes`)
| Screen / URL | Button / Input / Element | Dependency / Pre-requisite | Test Action | Expected Result | Pass/Fail |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `/clients` | `+ Add Client` button | Office role permission (`view_clients`) | Click button | Navigates to client intake form `/clients/create` or opens intake drawer | [ ] |
| `/clients/create` | `First Name`, `Last Name`, `DOB`, `Medicaid ID`, `Phone`, `Address` | Organization exists | Fill all required fields, click `Save Client` | Client created in DB, audit log written, redirect to client profile | [ ] |
| `/clients/create` | `Payer Selection` dropdown | Payer matrix configured | Select `MI73 (Home Health)` or `MI74 (Home Help)` | Payer attached to client record for billing and EVV | [ ] |
| `/clients` | `Search & Filters` (Status: Active / Inactive / Discharge, Payer filter) | Existing client records | Type query, toggle filters | Table dynamically filters rows matching criteria | [ ] |
| `/clients/{id}` | `Edit Profile` button | Client exists | Click button, modify phone or address, save | Client row updated, flash banner shown | [ ] |
| `/clients/{id}` | `Care Plan & Notes` tab | Client exists | Click tab, add care plan note, submit | Note saved with timestamp and author name | [ ] |
| `/clients/{id}` | `Discharge / Deactivate` button | Client active | Click button, confirm prompt | Client status changes to `Discharged`, future recurring shifts removed | [ ] |

---

### Module 4: Caregivers & Employees Management (`/caregivers`)
| Screen / URL | Button / Input / Element | Dependency / Pre-requisite | Test Action | Expected Result | Pass/Fail |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `/caregivers` | `+ Add Caregiver` button | Office role permission (`view_caregivers`) | Click button | Opens caregiver onboarding form | [ ] |
| `/caregivers/create` | Form inputs: `Name`, `DOB`, `SSN`, `Hire Date`, `CHAMPS Provider ID`, `Hourly Rate` | Organization exists | Fill inputs, assign `Caregiver` position, save | Caregiver created, validation confirms formatting | [ ] |
| `/caregivers` | `CHAMPS ID` field verification | State of Michigan provider record | Inspect Caregiver row | 7-digit CHAMPS ID displayed, used as ExternalID for HHAX | [ ] |
| `/caregivers/{id}` | `Skills & Availability` tab | Caregiver exists | Toggle weekly available time slots, save | Availability saved; scheduler will flag shifts outside this window | [ ] |
| `/caregivers/{id}` | `Sync to HHAeXchange` button | HHAX Implementation connected | Click sync button | Triggers Scenario `2-001` or `3-001`, displays transaction ID | [ ] |
| `/caregivers/{id}` | `Deactivate Employee` button | Caregiver active | Click deactivate, confirm | Status updated to `Inactive`, prevents new shift assignments | [ ] |

---

### Module 5: Service Authorizations (`/authorizations`)
| Screen / URL | Button / Input / Element | Dependency / Pre-requisite | Test Action | Expected Result | Pass/Fail |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `/authorizations` | `+ New Authorization` button | Client exists | Click button | Opens authorization creation modal | [ ] |
| `/authorizations/create` | `Client`, `Authorization Number`, `Procedure Code` (`G0151` / `T1019`), `Max Weekly Hours`, `Start Date`, `End Date` | Client exists | Fill inputs, enter 20 hours/week, click `Save` | Authorization created and linked to client | [ ] |
| `/authorizations` | `Status Badge` (Active, Expiring Soon, Expired, Exhausted) | Valid date ranges | Verify badge calculation | Correct badge displayed based on current date and consumed hours | [ ] |
| `/calendar` (Cross-check) | Schedule creation exceeding weekly hours | Active authorization with 20h limit | Schedule shift for 25 hours | System surfaces warning: "Shift exceeds authorized weekly hours limit" | [ ] |

---

### Module 6: Scheduling & Calendar Hub (`/calendar`, `/schedules`)
| Screen / URL | Button / Input / Element | Dependency / Pre-requisite | Test Action | Expected Result | Pass/Fail |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `/calendar` | `View Switcher` (Day, Week, Month) | None | Toggle between views | Calendar layout updates smoothly, preserving current date focus | [ ] |
| `/calendar` | `+ Add Shift` button (or clicking calendar cell) | Client and Caregiver exist | Click cell, select Client, Caregiver, Start Time (09:00), End Time (12:00), Service Code | Shift card appears on calendar, saved in DB | [ ] |
| `/calendar` | `Caregiver Overlap Conflict Check` | Caregiver already scheduled 09:00-12:00 | Try scheduling same Caregiver with another client 10:00-13:00 | System alerts: "Caregiver has an overlapping shift" | [ ] |
| `/calendar` | `Drag & Drop Shift Rescheduling` | Existing shift on calendar | Drag shift from Monday to Tuesday | Date updates, prompt asks to confirm, shift re-renders on new day | [ ] |
| `/calendar` | `Shift Details Modal` | Existing shift | Click shift card | Modal opens showing Client details, Caregiver, Service address, Status | [ ] |
| `/calendar` | `Cancel Shift` button | Unstarted shift | Click cancel, enter reason code, confirm | Shift status marked `Cancelled`, excluded from upcoming visit alerts | [ ] |

---

### Module 7: Electronic Visit Verification (EVV) & Clock-in / Out (`/mobile`, `/visit-reports`)
| Screen / URL | Button / Input / Element | Dependency / Pre-requisite | Test Action | Expected Result | Pass/Fail |
| :--- | :--- | :--- | :--- | :--- | :--- |
| Caregiver View | `Start Visit / Clock In` button | Assigned shift is for today; Caregiver logged in | Click `Clock In`, browser prompts for Geolocation permission | Lat/Long recorded, `actual_clock_in` timestamp set, visit status = `In Progress` | [ ] |
| Caregiver View | `Geofence Boundary Check` | Service address has GPS coords | Clock in from location > 500m away from client address | System records distance deviation, flags visit as `Location Needs Review` | [ ] |
| Caregiver View | `Care Tasks / Plan of Care Checklist` | Visit is in progress | Check completed ADL tasks (e.g. Bathing, Meal Prep, Mobility) | Tasks marked complete, saved to visit record | [ ] |
| Caregiver View | `Clock Out` button | Visit currently clocked in | Click `Clock Out`, capture ending GPS | `actual_clock_out` saved, visit duration calculated, status = `Completed` | [ ] |
| Caregiver View | `Client E-Sign Pad` | Clock out flow | Client signs using touch / mouse pad, click `Confirm Signature` | Signature PNG saved in storage, attached to visit record | [ ] |
| `/visit-reports/{id}` | `Approve Correction` button (Admin) | Visit with manual time adjustment or location variance | Click `Approve Correction` | Variance cleared, visit marked verified for billing | [ ] |

---

### Module 8: HHAeXchange (EVV Aggregator) Hub (`/integrations/hha`, `/settings`)
| Screen / URL | Button / Input / Element | Dependency / Pre-requisite | Test Action | Expected Result | Pass/Fail |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `/integrations/hha` | `Test Connection` button | Implementation credentials in vault | Click button | Executes Scenario `1-001`, displays HTTP 200 and acquired token preview | [ ] |
| `/integrations/hha` | `Export Completed Visits` button | Completed visit with NPI `1679459770` | Click export | Sends `POST /api/v2/visits`, receives HTTP 202, saves `transaction_id`, status = `pending` | [ ] |
| `/integrations/hha` | `Poll Transaction Status` button | Transaction ID exists from previous step | Click poll | Sends `GET /api/v2/visits/transactions/{tx}`, receives confirmed `EVVMSID` | [ ] |
| `/integrations/hha` | `Edit Exported Visit` button | Visit has confirmed `EVVMSID` | Modify visit time, click edit export | Sends `PUT /api/v2/visits/{evvmsid}`, receives HTTP 202 | [ ] |
| `/integrations/hha` | `Delete Exported Visit` button | Visit has confirmed `EVVMSID` | Click delete visit | Sends `DELETE /api/v2/visits/{evvmsid}`, receives HTTP 202, marks visit deleted in HHAX | [ ] |
| `/integrations/hha` | `Rejection / Error Inspector` | Rejected transaction (e.g. invalid Medicaid ID) | View rejected visit | Displays exact HHAX error code and remediation action | [ ] |

---

### Module 9: Billing & Claims Audit Hub (`/billing-claims-audit`, `/billing-status`)
| Screen / URL | Button / Input / Element | Dependency / Pre-requisite | Test Action | Expected Result | Pass/Fail |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `/billing-claims-audit` | Filter by Date Range & Payer (`MI73` / `MI74`) | Completed EVV visits exist | Select current month, click `Filter` | Displays all completed visits eligible for billing | [ ] |
| `/billing-claims-audit` | `Generate 837P Claims Batch` button | Unbilled, verified visits | Select visit checkboxes, click `Generate Batch` | Creates claims batch, generates EDI 837P payload, status = `Billed` | [ ] |
| `/billing-claims-audit` | `SIGMA Remittance Import` (File Upload) | SIGMA remittance CSV or statement PDF | Upload file, click `Import Remittance` | Parses lines, matches EFT document ID, reconciles paid amounts with claims | [ ] |
| `/billing-status` | `ERA 835 Reconciliation View` | Remittance imported | Inspect claim line items | Displays `Paid`, `Denied`, or `Underpaid` status with adjustment reason codes | [ ] |
| `/billing-claims-audit` | `Export Claims to CSV` button | Claims in table | Click `Export CSV` | Browser downloads formatted CSV containing all filtered claim records | [ ] |

---

### Module 10: Payroll Desk (`/payroll`)
| Screen / URL | Button / Input / Element | Dependency / Pre-requisite | Test Action | Expected Result | Pass/Fail |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `/payroll` | `Pay Period Selector` (Bi-weekly date range) | None | Select pay period (e.g. 1st to 15th) | Table refreshes showing all caregivers with completed hours in period | [ ] |
| `/payroll` | Caregiver Row: `Regular Hours`, `Overtime Hours` (>40h), `Gross Pay` | Completed visits with caregiver hourly pay rate | Verify calculations | OT correctly calculated at 1.5x regular rate for hours exceeding 40 in a work week | [ ] |
| `/payroll` | `Approve Timesheet` button | Caregiver hours unapproved | Click `Approve` | Timesheet locked, approved timestamp and admin ID recorded | [ ] |
| `/payroll` | `Export Payroll Summary` button | Approved timesheets | Click `Export Summary` | Downloads payroll CSV compatible with payroll processors (ADP / Gusto / QuickBooks) | [ ] |
| `/payroll/{employee_id}` | `Download Pay Stub (PDF)` button | Processed pay period | Click button | Generates downloadable PDF pay stub with gross pay, hours breakdown, and agency header | [ ] |

---

### Module 11: Compliance, Forms & E-Sign (`/compliance`, `/forms`)
| Screen / URL | Button / Input / Element | Dependency / Pre-requisite | Test Action | Expected Result | Pass/Fail |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `/forms` | `+ Create Custom Form` button | Admin role | Click button, use form builder to add fields | Form template created and available for assignment | [ ] |
| `/forms` | `Assign Form to Caregiver / Client` | Form template and recipient exist | Select recipient, click `Assign` | Form appears in recipient's pending task queue | [ ] |
| `/compliance` | `Document Expiration Monitor` | Caregivers with license expiration dates | Inspect table | Highlights expired licenses in Red, expiring within 30 days in Amber | [ ] |
| `/compliance` | `Upload Compliance Document` button | Caregiver or Client record | Upload PDF/Image (e.g. Driver License, CPR), save | File securely stored in `storage/app/compliance`, preview modal works | [ ] |

---

### Module 12: Staff, Roles & Global Settings (`/staff`, `/settings`)
| Screen / URL | Button / Input / Element | Dependency / Pre-requisite | Test Action | Expected Result | Pass/Fail |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `/staff` | `Invite Staff Member` button | Super Admin / Admin role | Enter name, email, assign role (Coordinator / Biller), click `Invite` | User created, invitation email dispatched | [ ] |
| `/staff/{id}` | `Role & Permission Editor` | Existing staff user | Toggle specific permissions (e.g. remove `view_payroll`), save | User cannot access `/payroll` (redirected with 403 Forbidden) | [ ] |
| `/staff/{id}` | `Reset 2FA` button | User with active 2FA | Click `Reset 2FA`, confirm | User's 2FA secret wiped; on next login, forced to set up 2FA anew | [ ] |
| `/settings` | `Agency Profile Settings` (Name, Phone, Fax, NPI, Tax ID) | Super Admin | Verify branding is "Serenity Cares LLC", Tax ID is `393517913`, NPI is `1679459770` | Values persist in database, displayed correctly across exports and headers | [ ] |
| `/settings` | `Credential Vault` tab | Super Admin | View integrations (HHA, ClaimMD, Availity) | Credentials encrypted at rest with `APP_KEY`, never displayed in plain text | [ ] |

---

## 3. Headed Browser Execution Instructions (Playwright / Manual)

### Running Automated Headed Tests via Playwright:
To run the automated browser test suite in headed mode on your local machine:

```bash
# 1. Ensure local server is running:
php artisan serve --port=8000 &

# 2. Run Playwright in headed mode with slow-motion for visual review:
npx playwright test playwright/phase3/stabilization.spec.ts --headed --workers=1
```

### Manual Headed Test Execution Procedure:
1. Open Google Chrome.
2. Navigate to `http://localhost:8000` (or your staging domain `https://app.serenitycaresmi.com`).
3. Follow the test checklist table above sequentially (Module 1 through Module 12).
4. Mark the `[ ]` checkbox with `[X]` for passed items, or record reproduction steps for any failed item.
