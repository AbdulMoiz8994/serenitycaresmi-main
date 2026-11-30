{{-- Brand colours for the Enroll Client / Add Caregiver wizards (Sep 2026).
     Maps the old blue/green utility classes to Serenity Cares pink + teal, scoped to .vx-brand,
     so nothing outside the wizard changes and no missing Tailwind classes are needed. --}}
@once
<style>
.vx-brand .border-blue-100\/50,.vx-brand .border-blue-100\/60,.vx-brand .border-blue-100,.vx-brand .border-blue-100\/40{border-color:#F5C6E4}
.vx-brand .border-blue-200,.vx-brand .border-blue-200\/70{border-color:#F0A8D4}
.vx-brand .bg-blue-50,.vx-brand .bg-blue-50\/60{background-color:#FDF5FA}
.vx-brand .bg-blue-100{background-color:#eef2f6}
.vx-brand .text-blue-500{color:#64748b}
.vx-brand .bg-blue-50.text-blue-500{color:#E569B6}
.vx-brand .text-blue-600,.vx-brand .text-blue-600\/80{color:#E569B6}
.vx-brand .text-blue-700,.vx-brand .text-blue-700\/90,.vx-brand .text-\[\#1e40af\]{color:#C94A9A}
.vx-brand .bg-green-500{background-color:#FCE8F5}
.vx-brand .bg-green-500.text-white{color:#E569B6}
.vx-brand .bg-\[\#E569B6\]{background-color:#E569B6}
.vx-brand .hover\:bg-\[\#C94A9A\]:hover{background-color:#C94A9A}
.vx-brand .shadow-blue-100{--tw-shadow-color:rgba(229,105,182,.18)}
.vx-brand .focus\:ring-blue-500\/10:focus,.vx-brand .focus\:ring-blue-500:focus{--tw-ring-color:rgba(229,105,182,.14)}
.vx-brand input[type=checkbox].text-blue-600{accent-color:#E569B6;color:#E569B6}
/* step rail: current = pink, done = soft pink with check, upcoming = neutral; amber marks the active card */
.vx-brand button.shadow-sm.border-blue-200{border-color:#6ECED9;box-shadow:0 1px 3px rgba(110,206,217,.25)}
</style>
@endonce