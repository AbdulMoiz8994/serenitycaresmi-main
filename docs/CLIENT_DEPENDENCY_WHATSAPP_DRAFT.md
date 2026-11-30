# Client Requirements & HHAX QA Resolution Status

## 1. Confirmed Integration Details (HHAeXchange Coordination)

As of November 24, 2026, the HHAeXchange Provider Integration team confirmed key parameters:

| Parameter | Confirmed Value | Notes |
| :--- | :--- | :--- |
| **Agency / Office NPI** | `1679459770` | Registered office NPI to eliminate error `101007 Office is not found` |
| **QA Payer ID** | `MI73` | State of MI Home Health (dummy EDI testing) |
| **Attestation Status** | **Approved** (Received: `2026-07-16`) | Attestation was officially received on July 16, 2026 |
| **App Server Origin IP** | `88.223.85.191` | Hostinger US Origin IP (outgoing API requests originate from here) |
| **Hostinger Edge / Proxy IPs** | `145.79.29.1`, `145.79.24.181` | Hostinger CDN / Ingress IPs |
| **QA Egress IP** | `202.47.32.220` | Local/QA testing egress IP |

---

## 2. Final Message for Client / PM (Ready to Send)

```text
Hi [Client / PM Name],

Thank you for confirming the update from HHAeXchange. This provides all the key parameters we needed:

1️⃣ Confirmed Parameters:
• Agency / Office NPI: 1679459770
• QA Payer ID: MI73 (State of MI Home Health)
• Michigan Attestation Status: Received & Approved (as of 07/16/2026)

2️⃣ Regarding HHAX’s Question on the Rejected File / External IDs:
The previous rejection ("101007: Office is not found based on Qualifier value") occurred because the visit payload was submitted prior to receiving Serenity’s confirmed Office NPI.
For HHAX support’s reference, the external identifiers submitted during our Phase 1 visit tests were:
• Batch Visits (Scenario 4-001): External IDs: 1-batch-1 through 1-batch-5
• Single Visit (Scenario 5-001): External ID: 1-single
• Dummy Patient Medicaid IDs: 911111111 through 955555555
Now that HHAX has confirmed the Agency NPI is 1679459770, our updated payloads will include this exact NPI, resolving the 101007 error on the next submission.

3️⃣ Action Required — IP Whitelisting:
Please open a support case with HHAX requesting the following egress IPs to be whitelisted for the Implementation environment (https://implementation.hhaexchange.com):
• Primary App Server IP (Hostinger Origin): 88.223.85.191
• Hostinger Edge / Proxy IPs: 145.79.29.1, 145.79.24.181
• QA / Developer Egress IP: 202.47.32.220

Once created, please share the Case Number with the HHAX coordinator so they can route it to their network team for immediate whitelisting.

4️⃣ Next Steps to Complete Testing:
As soon as the IPs are whitelisted:
• We will execute Test 4-001 and 4-002 with the confirmed NPI (1679459770) to acquire the confirmed EVVMSID.
• We will immediately run the remaining Test 7-001 (Edit Visit) and Test 8-001 (Delete Visit).
• Once all 10 QA scenarios pass, we will submit the final test results to HHAX to issue Serenity’s live Production API credentials.

Thank you!
```
