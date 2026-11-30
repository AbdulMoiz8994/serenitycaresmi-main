@extends('layouts.marketing-legal')

@section('content')
<div class="mono" style="display:inline-flex;align-items:center;gap:10px;padding:9px 14px;border-radius:12px;font-size:12.5px;letter-spacing:0.06em;color:var(--chipTx);background:var(--gl);box-shadow:inset 0 0 0 1px var(--glb)">
    <span style="width:8px;height:8px;border-radius:4px;background:var(--g2);box-shadow:0 0 12px var(--g2)"></span>
    LEGAL
</div>
<h1 style="margin-top:22px">Serenity Cares Terms of Service</h1>
<p class="meta">Effective date: October 1, 2026</p>

<div class="legal">
    <h2>1. Who we are and what these Terms cover</h2>
    <p>Serenity Cares is software for home care agencies, owned and operated by Serenity Cares LLC, a Michigan limited liability company ("Serenity Cares," "we," "us"). These Terms of Service ("Terms") govern your use of the Serenity Cares website at serenitycaresmi.com, the Serenity Cares web platform and the Serenity Cares mobile apps (together, the "Service"). By creating an account, logging in or using the Service, you agree to these Terms and to the Serenity Cares Privacy Policy at <a href="{{ route('privacy') }}">serenitycaresmi.com/privacy</a>. If you do not agree, do not use the Service.</p>
    <p>If you use the Service on behalf of a home care agency (an "Agency"), you confirm you have authority to bind that Agency. If an Agency has signed a separate subscription agreement or Business Associate Agreement ("BAA") with us, that signed agreement controls where it conflicts with these Terms.</p>

    <h2>2. Accounts and eligibility</h2>
    <p>You must be at least 18 years old and invited by an Agency or by Serenity Cares. The Service is not open to the public.</p>
    <p>Each Agency decides who gets an account, what they can see, and when access ends. The Agency is responsible for its users.</p>
    <p>You must give accurate information, keep your login private, use two-step verification when required, and tell us or your Agency right away if you think your account was accessed without permission.</p>
    <p>You are responsible for everything done under your account.</p>

    <h2>3. Agency responsibilities</h2>
    <p>Each Agency is solely responsible for:</p>
    <ul>
        <li>The care it provides; its compliance with Medicaid, Medicare, managed care plan, state licensing, labor and employment laws; and the accuracy of every claim, invoice, timesheet and report it submits.</li>
        <li>Hiring, screening, supervising, paying and disciplining its caregivers and staff. Serenity Cares is not the employer of any caregiver or Agency staff member.</li>
        <li>Getting any notices, consents and authorizations required to put client, caregiver and other personal information into the Service, including consent for texts and automated calls.</li>
        <li>Reviewing and approving work prepared by the Service, including AI-drafted items, before it is sent or relied on.</li>
        <li>Keeping its own copies of records it is legally required to keep, in addition to what is stored in the Service.</li>
    </ul>

    <h2>4. Acceptable use</h2>
    <p>You may not:</p>
    <ul>
        <li>Enter false, misleading or incomplete information, including visit times, locations, signatures or care notes.</li>
        <li>Clock in or out for someone else, or share your login.</li>
        <li>Access information you do not need for your job, or copy, screenshot, download or share client information outside the Service except as your Agency allows and the law permits.</li>
        <li>Interfere with, probe, reverse engineer, scrape or overload the Service, or get around its security.</li>
        <li>Upload malware or content you do not have the right to share.</li>
        <li>Use the Service for any unlawful purpose.</li>
    </ul>

    <h2>5. Visit verification, billing and records</h2>
    <p>The Service records visit times, locations and tasks for Electronic Visit Verification (EVV) and prepares billing, payroll and compliance information from what users enter. Serenity Cares does not submit claims on its own behalf, does not act as a billing agent, and does not guarantee that any claim, invoice or payment will be approved, paid or paid on time. Payers, state agencies and clearinghouses are independent third parties.</p>

    <h2>6. AI features</h2>
    <p>The Service uses automated tools and artificial intelligence, including third-party AI providers, to draft messages, read documents, place reminder and check-in calls, flag issues and suggest actions. AI output may be wrong or incomplete. It is not medical, legal, billing or employment advice. An authorized person at the Agency must review AI output before relying on it. AI providers are bound by written agreements to protect the data they process, and none receives health information until it has signed a BAA.</p>

    <h2>7. Texts, calls and email</h2>
    <p>By giving a phone number or email, you agree to receive messages about the Service and your work with your Agency, including automated texts, prerecorded or AI-voice calls, and email. These messages are operational, not marketing. Message and data rates may apply. Reply STOP to stop texts; some messages, such as security codes, are required to use the Service. Calls may be recorded and transcribed for quality, records and compliance.</p>

    <h2>8. Electronic signatures</h2>
    <p>You agree that signing, checking a box or clicking to accept in the Service is your legal signature under the federal E-SIGN Act and Michigan's Uniform Electronic Transactions Act, and has the same effect as a handwritten signature. You may ask your Agency for a paper copy of anything you sign.</p>

    <h2>9. Health and personal information</h2>
    <p>For protected health information ("PHI"), Serenity Cares acts as a business associate of the Agency under HIPAA and handles PHI only as allowed by its BAA with the Agency and by law. The Agency's own privacy notice governs how it uses its clients' information. Our Privacy Policy explains how we handle all other personal information.</p>

    <h2>10. Fees</h2>
    <p>Agencies pay the fees in their subscription agreement or order form. Caregivers and other individual users do not pay to use the app. We do not sell anything through in-app purchase.</p>

    <h2>11. Ownership and license</h2>
    <p>Serenity Cares owns the Service, the Serenity Cares name and logo, and all software, designs and content we provide. We give you a limited, personal, non-exclusive, non-transferable, revocable license to use the Service for your Agency's work while these Terms are in effect. Agencies own the data they put into the Service. We may use de-identified, aggregated data that does not identify any person or Agency to operate, secure and improve the Service, only as permitted by law and the BAA. If you send us ideas or feedback, we may use them without owing you anything.</p>

    <h2>12. Third-party services</h2>
    <p>The Service connects to third-party services such as payer portals, clearinghouses, payroll, e-signature, phone, texting and email providers. Their terms apply to your use of them. We are not responsible for their availability, accuracy or actions.</p>

    <h2>13. Suspension, termination and account deletion</h2>
    <p>We or your Agency may suspend or end your access at any time, including for a breach of these Terms, a security risk, suspected fraud, or when your job with the Agency ends. You may request deletion of your account at any time in the app under Settings, then Account, then Delete Account. Deletion is explained in the Privacy Policy. Some records must be kept by law, including Medicaid visit and billing records, which are kept for at least 7 years after the date of service. Sections 3 through 6, 9, 11 and 14 through 19 survive termination.</p>

    <h2>14. Disclaimers</h2>
    <p>THE SERVICE IS PROVIDED "AS IS" AND "AS AVAILABLE." TO THE FULLEST EXTENT ALLOWED BY LAW, SERENITY CARES DISCLAIMS ALL WARRANTIES, EXPRESS OR IMPLIED, INCLUDING MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE, ACCURACY AND NON-INFRINGEMENT. WE DO NOT PROMISE THE SERVICE WILL BE UNINTERRUPTED, ERROR-FREE OR MEET EVERY REGULATORY REQUIREMENT THAT APPLIES TO YOU. THE SERVICE DOES NOT PROVIDE CARE AND IS NOT A SUBSTITUTE FOR PROFESSIONAL JUDGMENT. IN AN EMERGENCY, CALL 911.</p>

    <h2>15. Limitation of liability</h2>
    <p>TO THE FULLEST EXTENT ALLOWED BY LAW, SERENITY CARES AND ITS OWNERS, MEMBERS, EMPLOYEES AND CONTRACTORS WILL NOT BE LIABLE FOR ANY INDIRECT, INCIDENTAL, SPECIAL, CONSEQUENTIAL OR PUNITIVE DAMAGES, OR FOR LOST PROFITS, REVENUE, DATA, DENIED OR DELAYED CLAIMS, RECOUPMENTS, PENALTIES OR WAGES, EVEN IF WARNED THEY WERE POSSIBLE. OUR TOTAL LIABILITY FOR ALL CLAIMS RELATED TO THE SERVICE IS LIMITED TO THE GREATER OF (A) THE FEES THE AGENCY PAID US IN THE 12 MONTHS BEFORE THE CLAIM AROSE OR (B) $100. SOME LAWS DO NOT ALLOW THESE LIMITS, SO THEY APPLY ONLY AS FAR AS THE LAW ALLOWS.</p>

    <h2>16. Indemnity</h2>
    <p>You and, where applicable, your Agency will defend and hold harmless Serenity Cares and its owners, members, employees and contractors from claims, losses, fines and costs (including reasonable attorneys' fees) arising from: your use of the Service; information you enter; false or inaccurate records, claims or signatures; your violation of these Terms or the law; or, for Agencies, their care, employment and billing practices.</p>

    <h2>17. Disputes, arbitration and class-action waiver</h2>
    <p>Please read this section carefully. It affects your rights.</p>
    <p>Michigan law governs these Terms, without regard to conflict-of-law rules, along with the Federal Arbitration Act.</p>
    <p>Before filing any claim, email us at <a href="mailto:info@serenitycaresmi.com">info@serenitycaresmi.com</a> and try in good faith to resolve it for 30 days.</p>
    <p>Any unresolved dispute will be decided by binding individual arbitration administered by the American Arbitration Association under its applicable rules, in Oakland County, Michigan, or by video. Either party may instead bring an individual claim in small claims court.</p>
    <p>You and Serenity Cares each waive the right to a jury trial and to take part in a class, collective or representative action.</p>
    <p>You may opt out of arbitration within 30 days of first accepting these Terms by emailing <a href="mailto:info@serenitycaresmi.com">info@serenitycaresmi.com</a> with your name and the words "arbitration opt-out."</p>
    <p>Either party may go to court for an injunction to protect intellectual property or stop unauthorized access.</p>
    <p>Any lawsuit that is allowed will be filed only in the state or federal courts serving Oakland County, Michigan.</p>
    <p>This section does not cover disputes between a caregiver and their Agency employer, which are governed by their own employment terms.</p>

    <h2>18. Apple App Store terms</h2>
    <p>If you downloaded the app from the Apple App Store:</p>
    <ul>
        <li>These Terms are between you and Serenity Cares only, not Apple. Serenity Cares, not Apple, is solely responsible for the app and its content.</li>
        <li>Your license is limited to using the app on Apple-branded devices you own or control, as allowed by the Usage Rules in the Apple Media Services Terms and Conditions.</li>
        <li>Apple has no obligation to provide maintenance or support for the app.</li>
        <li>If the app fails to conform to any applicable warranty, you may notify Apple, and Apple may refund the purchase price, if any. To the maximum extent allowed by law, Apple has no other warranty obligation for the app.</li>
        <li>Serenity Cares, not Apple, is responsible for addressing any claims relating to the app, including product liability claims, claims that the app fails to meet legal or regulatory requirements, and consumer protection, privacy or similar claims.</li>
        <li>Serenity Cares, not Apple, is responsible for investigating, defending, settling and discharging any claim that the app infringes a third party's intellectual property rights.</li>
        <li>You confirm you are not in a country subject to a U.S. Government embargo or listed as a terrorist-supporting country, and are not on any U.S. Government list of prohibited or restricted parties.</li>
        <li>You must follow applicable third-party terms, such as your wireless carrier's, when using the app.</li>
        <li>Apple and its subsidiaries are third-party beneficiaries of these Terms and may enforce them against you.</li>
        <li>Questions, complaints or claims about the app go to Serenity Cares at the contact details in Section 20.</li>
    </ul>
    <p>The same principles apply to the Google Play Store if the app is offered there.</p>

    <h2>19. Changes and general terms</h2>
    <p>We may update these Terms. We will post the new version with a new effective date and, for material changes, notify you in the app or by email. Continuing to use the Service means you accept the update. Material changes do not apply to a dispute already started.</p>
    <p>These Terms, the Privacy Policy and any signed Agency agreement or BAA are the entire agreement about the Service.</p>
    <p>If any part of these Terms is unenforceable, the rest stays in effect. Our failure to enforce a term is not a waiver.</p>
    <p>You may not transfer these Terms. We may transfer them in a merger, acquisition or sale of assets, or to an affiliate.</p>
    <p>We are not liable for delays caused by events beyond our reasonable control.</p>

    <h2>20. Contact</h2>
    <p>
        Serenity Cares LLC<br>
        24423 Southfield Rd, Suite 200<br>
        Southfield, MI 48075<br>
        <a href="mailto:info@serenitycaresmi.com">info@serenitycaresmi.com</a><br>
        serenitycaresmi.com
    </p>
</div>
@endsection
