<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use CreatesHadirWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();
    }

    public static function roles(): array
    {
        return [
            'super admin' => ['superAdminUser'],
            'HR admin' => ['hrUser'],
            'manager' => ['managerUser'],
            'employee' => ['employeeUser'],
            'auditor' => ['auditorUser'],
        ];
    }

    #[DataProvider('roles')]
    public function test_history_does_not_override_shared_notifications(string $userProperty): void
    {
        $user = $this->{$userProperty};
        foreach (range(1, 26) as $index) {
            $this->makeNotification($user);
        }
        $this->makeNotification($user)->markAsRead();
        $this->makeNotification(User::factory()->create());

        $this->actingAsVerified($user)->get('/notifications')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('notifications/index')
                ->has('notifications', 8)
                ->has('notifications.0.id')
                ->missing('notifications.data')
                ->where('unreadNotifications', 26)
                ->where('unread', 26)
                ->has('notificationHistory.data', 25)
                ->where('notificationHistory.total', 27)
                ->where('notificationHistory.per_page', 25)
                ->where('notificationHistory.last_page', 2));

        $this->get('/notifications?page=2')->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('notifications', 8)
                ->has('notificationHistory.data', 2)
                ->where('notificationHistory.current_page', 2));
    }

    #[DataProvider('roles')]
    public function test_read_and_read_all_are_scoped_to_the_current_user(string $userProperty): void
    {
        $user = $this->{$userProperty};
        $own = $this->makeNotification($user, '/dashboard');
        $remaining = $this->makeNotification($user);
        $other = $this->makeNotification(User::factory()->create());

        $this->actingAsVerified($user)
            ->post('/notifications/'.$other->id.'/read')->assertNotFound();
        $this->assertNull($other->fresh()->read_at);

        $this->post('/notifications/'.$own->id.'/read')->assertRedirect('/dashboard');
        $this->assertNotNull($own->fresh()->read_at);
        $this->assertNull($remaining->fresh()->read_at);

        $this->from('/notifications')->post('/notifications/read-all')
            ->assertRedirect('/notifications')
            ->assertSessionHas('success');
        $this->assertNotNull($remaining->fresh()->read_at);
        $this->assertNull($other->fresh()->read_at);
        $this->assertSame(2, $user->notifications()->count());

        $this->get('/notifications')->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('notifications', [])
                ->where('unreadNotifications', 0)
                ->where('unread', 0)
                ->has('notificationHistory.data', 2));
    }

    private function makeNotification(User $user, ?string $url = null): DatabaseNotification
    {
        return $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'test',
            'data' => ['title' => 'Test notification', 'message' => 'Test message', 'url' => $url],
        ]);
    }
}
