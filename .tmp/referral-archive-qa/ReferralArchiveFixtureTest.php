<?php

use App\Models\Referral;
use App\Models\User;
use Tests\Feature\ReferralCreationTest;

class ReferralArchiveFixtureTest extends ReferralCreationTest
{
    public function test_render_active_and_archived_referrals(): void
    {
        $user = User::create(['name' => 'Sample BHW With a Long Name', 'password' => bcrypt('sample'), 'role' => 'bhw']);
        $referral = Referral::create([
            'name' => 'Sample Resident',
            'date_of_referral' => today()->toDateString(),
            'gender' => 'Male',
            'age' => 21,
            'address' => 'Sample address',
            'file_path' => 'referrals/sample.pdf',
            'user_id' => $user->id,
        ]);
        $active = $this->actingAs($user)->get(route('referrals.index'))->assertOk();
        file_put_contents(__DIR__.'/active.html', $active->getContent());
        $this->patch(route('referrals.archive', $referral))->assertRedirect();
        $archived = $this->get(route('referrals.index', ['filter' => 'archived']))->assertOk();
        file_put_contents(__DIR__.'/archived.html', $archived->getContent());
    }
}
