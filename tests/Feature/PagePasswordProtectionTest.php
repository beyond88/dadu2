<?php

namespace Tests\Feature;

use App\Models\PageAccessSession;
use App\Models\PageAccessSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PagePasswordProtectionTest extends TestCase
{
    use DatabaseTransactions;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name'     => 'Page Access Tester',
            'email'    => 'page_access_tester@example.test',
            'username' => 'page_access_tester',
            'password' => Hash::make('secret123'),
            'status'   => User::STATUS_ACTIVE,
        ]);

        $this->user->assignRole(Role::where('name', 'Super Admin')->firstOrFail());

        PageAccessSetting::updateOrCreate(
            ['page_slug' => 'accounts'],
            [
                'is_protected'            => true,
                'password_hash'           => Hash::make('pagepass'),
                'session_timeout_seconds' => 900,
            ]
        );
    }

    /** @test */
    public function a_protected_page_is_locked_until_the_password_is_entered()
    {
        $this->actingAs($this->user)
            ->get('/admin/accounts')
            ->assertStatus(423)
            ->assertSee('Page Locked');
    }

    /** @test */
    public function unlocking_issues_a_token_and_opens_the_page()
    {
        $this->actingAs($this->user)
            ->postJson('/admin/page-access/unlock', [
                'page_slug' => 'accounts',
                'password'  => 'pagepass',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('page_access_sessions', [
            'user_id'   => $this->user->id,
            'page_slug' => 'accounts',
            'is_locked' => 0,
        ]);

        $this->get('/admin/accounts')->assertOk();
    }

    /** @test */
    public function a_wrong_password_is_rejected_and_issues_no_token()
    {
        $this->actingAs($this->user)
            ->postJson('/admin/page-access/unlock', [
                'page_slug' => 'accounts',
                'password'  => 'wrong-password',
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertDatabaseMissing('page_access_sessions', [
            'user_id'   => $this->user->id,
            'page_slug' => 'accounts',
        ]);
    }

    /** @test */
    public function an_idle_session_re_locks_the_page()
    {
        $this->actingAs($this->user)
            ->postJson('/admin/page-access/unlock', [
                'page_slug' => 'accounts',
                'password'  => 'pagepass',
            ])->assertOk();

        $this->get('/admin/accounts')->assertOk();

        // Push the last activity beyond the 15 minute window.
        PageAccessSession::forUserPage($this->user->id, 'accounts')
            ->update(['last_activity_at' => now()->subMinutes(16)]);

        $this->get('/admin/accounts')->assertStatus(423);

        $this->assertDatabaseHas('page_access_sessions', [
            'user_id'   => $this->user->id,
            'page_slug' => 'accounts',
            'is_locked' => 1,
        ]);
    }

    /** @test */
    public function an_unprotected_page_is_never_challenged()
    {
        PageAccessSetting::updateOrCreate(
            ['page_slug' => 'transactions'],
            ['is_protected' => false, 'password_hash' => Hash::make('pagepass')]
        );

        $this->actingAs($this->user)->get('/admin/transactions')->assertOk();
    }

    /** @test */
    public function protection_stays_dormant_while_no_password_is_set()
    {
        PageAccessSetting::where('page_slug', 'accounts')->update(['password_hash' => null]);

        $this->actingAs($this->user)->get('/admin/accounts')->assertOk();
    }

    /** @test */
    public function logging_out_clears_every_page_unlock_for_that_user()
    {
        $this->actingAs($this->user)
            ->postJson('/admin/page-access/unlock', [
                'page_slug' => 'accounts',
                'password'  => 'pagepass',
            ])->assertOk();

        $this->get('/admin/logout')->assertRedirect('/admin/login');

        $this->assertDatabaseMissing('page_access_sessions', [
            'user_id' => $this->user->id,
        ]);
    }

    /** @test */
    public function changing_the_page_password_revokes_existing_unlocks()
    {
        $this->actingAs($this->user)
            ->postJson('/admin/page-access/unlock', [
                'page_slug' => 'accounts',
                'password'  => 'pagepass',
            ])->assertOk();

        $this->put('/admin/page-password-settings/password', [
            'current_password'      => 'pagepass',
            'password'              => 'newpagepass',
            'password_confirmation' => 'newpagepass',
        ])->assertRedirect();

        $this->assertDatabaseMissing('page_access_sessions', [
            'user_id'   => $this->user->id,
            'page_slug' => 'accounts',
        ]);

        $this->get('/admin/accounts')->assertStatus(423);
    }

    /** @test */
    public function changing_the_page_password_requires_the_current_one()
    {
        $this->actingAs($this->user)
            ->put('/admin/page-password-settings/password', [
                'current_password'      => 'not-the-password',
                'password'              => 'newpagepass',
                'password_confirmation' => 'newpagepass',
            ])
            ->assertSessionHasErrors('current_password');
    }

    /** @test */
    public function each_user_holds_their_own_unlock()
    {
        $other = User::create([
            'name'     => 'Second Tester',
            'email'    => 'page_access_tester2@example.test',
            'username' => 'page_access_tester2',
            'password' => Hash::make('secret123'),
            'status'   => User::STATUS_ACTIVE,
        ]);
        $other->assignRole(Role::where('name', 'Super Admin')->firstOrFail());

        $this->actingAs($this->user)
            ->postJson('/admin/page-access/unlock', [
                'page_slug' => 'accounts',
                'password'  => 'pagepass',
            ])->assertOk();

        // A different user, with their own session, is still challenged.
        $this->flushSession();
        $this->actingAs($other)->get('/admin/accounts')->assertStatus(423);
    }

    /** @test */
    public function the_settings_page_lists_pages_and_saves_the_selection()
    {
        $this->actingAs($this->user)
            ->get('/admin/page-password-settings')
            ->assertOk()
            ->assertSee('Accounts')
            ->assertSee('Transactions');

        $this->post('/admin/page-password-settings', [
            'pages'                   => ['transactions'],
            'session_timeout_seconds' => 1800,
        ])->assertRedirect();

        $this->assertDatabaseHas('page_access_settings', [
            'page_slug'               => 'transactions',
            'is_protected'            => 1,
            'session_timeout_seconds' => 1800,
        ]);

        $this->assertDatabaseHas('page_access_settings', [
            'page_slug'    => 'accounts',
            'is_protected' => 0,
        ]);
    }

    /** @test */
    public function a_non_super_admin_cannot_reach_the_settings_page()
    {
        $manager = User::create([
            'name'     => 'Manager Tester',
            'email'    => 'page_access_manager@example.test',
            'username' => 'page_access_manager',
            'password' => Hash::make('secret123'),
            'status'   => User::STATUS_ACTIVE,
        ]);
        $manager->assignRole(Role::where('name', 'Manager')->firstOrFail());

        $this->actingAs($manager)->get('/admin/page-password-settings')->assertStatus(403);
    }

    /** @test */
    public function the_timeout_slider_range_is_enforced()
    {
        $this->actingAs($this->user)
            ->post('/admin/page-password-settings', [
                'pages'                   => ['accounts'],
                'session_timeout_seconds' => 7200,
            ])
            ->assertSessionHasErrors('session_timeout_seconds');
    }

    /** Half a minute is the tightest the lock goes. */
    public function test_a_thirty_second_timeout_is_accepted()
    {
        $this->actingAs($this->user)
            ->post('/admin/page-password-settings', [
                'pages'                   => ['accounts'],
                'session_timeout_seconds' => 30,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('page_access_settings', [
            'page_slug'               => 'accounts',
            'session_timeout_seconds' => 30,
        ]);
    }

    /** Anything under 30 seconds is rejected rather than silently rounded. */
    public function test_below_thirty_seconds_is_rejected()
    {
        $this->actingAs($this->user)
            ->post('/admin/page-password-settings', [
                'pages'                   => ['accounts'],
                'session_timeout_seconds' => 10,
            ])
            ->assertSessionHasErrors('session_timeout_seconds');
    }

    /** A 30 second unlock really does expire after 30 seconds of idling. */
    public function test_a_thirty_second_session_idles_out()
    {
        PageAccessSetting::where('page_slug', 'accounts')
            ->update(['session_timeout_seconds' => 30]);

        $this->actingAs($this->user)
            ->postJson('/admin/page-access/unlock', [
                'page_slug' => 'accounts',
                'password'  => 'pagepass',
            ])->assertOk();

        $this->actingAs($this->user)->get('/admin/accounts')->assertOk();

        // Idle past the window without waiting on the clock.
        PageAccessSession::where('user_id', $this->user->id)
            ->where('page_slug', 'accounts')
            ->update(['last_activity_at' => now()->subSeconds(45)]);

        $this->actingAs($this->user)->get('/admin/accounts')->assertStatus(423);
    }
}
