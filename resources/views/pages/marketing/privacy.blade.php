@extends('layouts.marketing-legal')

@section('content')
<div class="mono" style="display:inline-flex;align-items:center;gap:10px;padding:9px 14px;border-radius:12px;font-size:12.5px;letter-spacing:0.06em;color:var(--chipTx);background:var(--gl);box-shadow:inset 0 0 0 1px var(--glb)">
    <span style="width:8px;height:8px;border-radius:4px;background:var(--g2);box-shadow:0 0 12px var(--g2)"></span>
    LEGAL
</div>
<h1 style="margin-top:22px">Serenity Cares Privacy Policy</h1>
<p class="meta">Effective date: October 1, 2026</p>

<div class="legal">
    <h2>1. Who this policy covers</h2>
    <p>This Privacy Policy explains how Serenity Cares LLC ("Serenity Cares," "we," "us") collects, uses, shares and protects information through the Serenity Cares website at serenitycaresmi.com, the Serenity Cares web platform and the Serenity Cares mobile apps (the "Service"). The Service is used by home care agencies ("Agencies") and their office staff and caregivers.</p>
    <p>When an Agency puts its clients' health information into the Service, we process it on the Agency's behalf as its business associate under HIPAA. That information is governed by our Business Associate Agreement ("BAA") with the Agency and by the Agency's own Notice of Privacy Practices. Questions about a client's records should go to the Agency first.</p>

    <h2>2. Information we collect</h2>
    <table>
        <thead>
            <tr>
                <th>Category</th>
                <th>Examples</th>
                <th>Where it comes from</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Account and login</td>
                <td>Name, email, phone, role, Agency, password (stored encrypted), two-step verification codes</td>
                <td>You or your Agency</td>
            </tr>
            <tr>
                <td>Caregiver employment records</td>
                <td>Date of birth, address, Social Security number, ID documents, background check results, tax forms, direct deposit details</td>
                <td>You or your Agency</td>
            </tr>
            <tr>
                <td>Client health information</td>
                <td>Name, date of birth, address, Medicaid or health plan ID, care needs, authorizations, visit and task records</td>
                <td>The Agency</td>
            </tr>
            <tr>
                <td>Precise location</td>
                <td>GPS location when you clock in and clock out of a visit</td>
                <td>Your device, with your permission</td>
            </tr>
            <tr>
                <td>Visit activity</td>
                <td>Clock times, tasks completed, notes, signatures, photos and documents you upload with your camera or files</td>
                <td>You</td>
            </tr>
            <tr>
                <td>Communications</td>
                <td>Texts, call recordings and transcripts, emails and in-app messages with the Agency or our automated tools</td>
                <td>You, the Agency, our communication providers</td>
            </tr>
            <tr>
                <td>Device and usage</td>
                <td>Device model, operating system, app version, IP address, crash logs, push notification token</td>
                <td>Your device</td>
            </tr>
            <tr>
                <td>Website visitors</td>
                <td>Name, work email, phone and Agency name from demo requests; essential cookies</td>
                <td>You</td>
            </tr>
        </tbody>
    </table>
    <p>We do not use Apple Health (HealthKit), your contacts, or background location when you are not on a visit.</p>

    <h2>3. How we use information</h2>
    <ul>
        <li>Run the Service: accounts, scheduling, clock-in and clock-out, EVV, documents, e-signatures, billing and payroll preparation, and compliance tracking.</li>
        <li>Verify that visits happened where and when reported, as Medicaid and managed care plans require.</li>
        <li>Send operational texts, calls, emails and push notifications, such as clock-in reminders, security codes and monthly check-ins.</li>
        <li>Keep the Service secure, prevent fraud and fix problems.</li>
        <li>Meet legal, audit and record-keeping obligations.</li>
        <li>Improve the Service using de-identified, aggregated information.</li>
    </ul>
    <p>We do not sell personal information. We do not use it for advertising, and we do not track you across other companies' apps or websites.</p>

    <h2>4. Artificial intelligence and automated tools</h2>
    <p>Serenity Cares uses third-party AI providers to read documents, draft messages, flag issues and place automated voice calls, such as clock-in reminders and monthly check-in calls. When a feature uses AI, the information it needs, which can include your name, phone number, visit details and call audio, is sent to that provider to produce the result.</p>
    <p>We ask for your explicit permission before we share your information with third-party AI: caregivers give it in the in-app agreement at first login, and office users through their Agency's agreement.</p>
    <p>AI providers are bound by written contracts to use the data only to provide the service to us, keep it secure and not use it to train their models. No AI provider receives health information until it has signed a BAA.</p>
    <p>AI output is reviewed and approved by a person at the Agency before decisions are made.</p>
    <p>You can withdraw your permission for AI voice calls by contacting your Agency or us. The Agency will then reach you another way.</p>

    <h2>5. How we share information</h2>
    <p>We share information only as needed to run the Service:</p>
    <ul>
        <li>With your Agency, which controls its own records.</li>
        <li>With service providers that host, secure and operate the Service for us, such as cloud hosting, phone and texting, AI, email, e-signature, claims submission and payroll providers. Each is bound by contract to protect the information to the same or greater standard as this policy. We share health information with a service provider only after it has signed a BAA.</li>
        <li>With payers and government agencies, such as Medicaid, managed care plans and EVV aggregators, when the Agency directs us to for billing, EVV or compliance.</li>
        <li>For legal reasons, when required by law, subpoena or court order, or to protect the rights, safety and security of users, clients or Serenity Cares.</li>
        <li>In a business transfer, such as a merger or sale, subject to this policy.</li>
    </ul>
    <p><strong>Text messaging:</strong> Mobile phone numbers and text messaging consent are never shared with third parties or affiliates for marketing or promotional purposes.</p>

    <h2>6. Social Security numbers</h2>
    <p>We protect Social Security numbers as required by Michigan's Social Security Number Privacy Act. Only people who need them for payroll, tax, background check or enrollment purposes can see them. They are encrypted, masked on screen, never sent by unencrypted email or text, never used as a login or printed on cards, and are disposed of securely when no longer required. Unlawful access or disclosure by staff results in discipline up to and including termination.</p>

    <h2>7. Security</h2>
    <p>We use encryption in transit and at rest, HIPAA-eligible U.S. hosting, role-based access, two-step verification, automatic sign-out, audit logs and regular backups. No system is perfectly secure. If a breach affects your information, we will notify the Agency and, where required, you, as HIPAA and Michigan law require.</p>

    <h2>8. How long we keep information</h2>
    <table>
        <thead>
            <tr>
                <th>Information</th>
                <th>How long we keep it</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Visit, EVV, billing, payroll and client records</td>
                <td>At least 7 years after the date of service, as Michigan law requires for Medicaid records (MCL 400.111b), or longer if a payer contract or audit requires</td>
            </tr>
            <tr>
                <td>Call recordings and transcripts</td>
                <td>7 years after the date of the call, or longer if a payer contract or audit requires</td>
            </tr>
            <tr>
                <td>Caregiver employment and background check records</td>
                <td>As long as the Agency must keep them under employment and Medicaid rules</td>
            </tr>
            <tr>
                <td>Account and login information</td>
                <td>While your account is active, then deleted or de-identified unless a record above requires it</td>
            </tr>
            <tr>
                <td>Website demo requests</td>
                <td>2 years</td>
            </tr>
        </tbody>
    </table>
    <p>When the retention period ends, we delete or de-identify the information.</p>

    <h2>9. Your choices and rights</h2>
    <ul>
        <li><strong>See or correct your information:</strong> Ask your Agency, or email us at <a href="mailto:info@serenitycaresmi.com">info@serenitycaresmi.com</a>.</li>
        <li><strong>Location:</strong> You can turn off location for Serenity Cares in your phone's Settings. Location is required to clock in and out, so your Agency may need you to verify visits another way.</li>
        <li><strong>Texts:</strong> Reply STOP to stop texts. Security codes and some visit messages are required to use the Service.</li>
        <li><strong>Push notifications:</strong> Turn them off in your phone's Settings.</li>
        <li><strong>Withdraw consent</strong> for AI calls or other optional processing by contacting your Agency or us.</li>
        <li><strong>Delete your account:</strong> In the app, go to Settings, then Account, then Delete Account, or email <a href="mailto:info@serenitycaresmi.com">info@serenitycaresmi.com</a>. Because Serenity Cares is used in a regulated healthcare setting, your Agency may confirm the request. We will confirm when deletion is complete, within 30 days. We delete your account and the personal information we are not required to keep. Records that Medicaid, tax or employment law require us or your Agency to keep are retained for the periods above and then deleted.</li>
    </ul>

    <h2>10. Children</h2>
    <p>Serenity Cares accounts are only for adults 18 and older. We do not knowingly collect information from children through the Service, except client records an Agency enters about a minor it serves, which are protected under HIPAA.</p>

    <h2>11. Where information is stored</h2>
    <p>Information is stored and processed in the United States.</p>

    <h2>12. Changes to this policy</h2>
    <p>We will post any update at serenitycaresmi.com/privacy with a new effective date. For material changes, we will notify you in the app or by email before they take effect.</p>

    <h2>13. Contact</h2>
    <p>
        Serenity Cares LLC, Attn: Privacy<br>
        24423 Southfield Rd, Suite 200<br>
        Southfield, MI 48075<br>
        <a href="mailto:info@serenitycaresmi.com">info@serenitycaresmi.com</a>
    </p>
</div>
@endsection
