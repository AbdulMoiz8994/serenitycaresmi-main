<?php

use App\Models\User;

beforeEach(function () {
    seedModuleBasics();
    $this->org = $this->createOrganization();
});

test('Add MILogin credentials opens the CHAMPS & Provider editor that is on the same page', function () {
    $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $this->org->id]);
    $caregiver = $this->createEmployee($this->org->id, ['first_name' => 'Hana', 'last_name' => 'Test', 'position' => 'Caregiver']);

    $this->actingAsWithTwoFactor($admin)->get(route('caregivers.show', $caregiver->id))
        ->assertOk()
        ->assertSee('Add MILogin credentials')
        ->assertSee('data-open-section="champs"', false)   // the button
        ->assertSee('data-section="champs"', false)        // the editor it opens
        ->assertSee('name="milogin_password"', false);     // where the login is typed
});

test('once both MILogin fields are on file the button is replaced by the ready message', function () {
    $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $this->org->id]);
    $caregiver = $this->createEmployee($this->org->id, ['first_name' => 'Ivy', 'last_name' => 'Test', 'position' => 'Caregiver', 'milogin_user_id' => 'ivy.milogin', 'milogin_password' => 'a-password']);

    $this->actingAsWithTwoFactor($admin)->get(route('caregivers.show', $caregiver->id))
        ->assertOk()
        ->assertDontSee('data-open-section="champs"', false)
        ->assertSee('Credentials on file');
});
