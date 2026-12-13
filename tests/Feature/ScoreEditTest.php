<?php

namespace Tests\Feature;

use App\Livewire\QueueBoard;
use App\Models\LiveSession;
use App\Models\User;
use App\Services\LiveSessionService;
use App\Services\OverlayTokenService;
use App\Services\QueueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

/** "Atur skor": skor Win/Lose diketik langsung, mis. melanjutkan skor tantangan dari live sebelumnya. */
class ScoreEditTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private LiveSession $session;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->session = app(LiveSessionService::class)->start($this->owner, 'Live');
        $this->actingAs($this->owner);
    }

    public function test_streamer_types_the_score_and_overlay_follows(): void
    {
        $board = Livewire::test(QueueBoard::class, ['session' => $this->session])
            ->assertSeeHtml('wire:click="openScoreEditor"')
            ->assertDontSeeHtml('class="qb-score-form"')
            ->call('openScoreEditor')
            ->assertSet('editingScore', true)
            ->assertSeeHtml('class="qb-score-form"')
            ->assertSeeHtml('inputmode="numeric" min="0" max="9999"')
            ->assertSet('scoreWins', '0')
            ->set('scoreWins', '111')
            ->set('scoreLosses', '17')
            ->call('saveScore')
            ->assertHasNoErrors()
            ->assertSet('editingScore', false)
            ->assertDispatched('notify', message: 'Skor diatur: 111–17.');

        $this->assertSame([111, 17], [$this->session->refresh()->wins, $this->session->losses]);

        $token = app(OverlayTokenService::class)->current($this->owner);
        $this->getJson("/api/overlay/{$token}")->assertJsonPath('data.score', ['wins' => 111, 'losses' => 17]);

        // Tombol +1 yang lama tetap jalan di atas skor yang diketik.
        $board->call('addScore', 'win')->assertDispatched('notify', message: 'Menang dicatat. Skor 112–17.');
        $this->assertSame(112, $this->session->refresh()->wins);

        // Membuka lagi editor memuat skor terbaru.
        $board->call('openScoreEditor')->assertSet('scoreWins', '112')->assertSet('scoreLosses', '17');
    }

    public function test_invalid_scores_are_rejected_and_score_stays(): void
    {
        $this->session->forceFill(['wins' => 5, 'losses' => 2])->save();

        foreach ([['-1', 'scoreWins'], ['10000', 'scoreWins'], ['abc', 'scoreWins'], ['1.5', 'scoreWins'], ['', 'scoreWins']] as [$value, $field]) {
            $board = Livewire::test(QueueBoard::class, ['session' => $this->session])
                ->call('openScoreEditor')
                ->set($field, $value)
                ->call('saveScore');

            $this->assertTrue($board->errors()->has($field), 'Nilai '.json_encode($value).' seharusnya ditolak (jadi '.json_encode($board->get($field)).').');
            $board->assertSet('editingScore', true);
        }

        Livewire::test(QueueBoard::class, ['session' => $this->session])
            ->call('openScoreEditor')->set('scoreLosses', '-3')->call('saveScore')->assertHasErrors(['scoreLosses']);

        $this->assertSame([5, 2], [$this->session->refresh()->wins, $this->session->losses]);
    }

    public function test_score_can_only_be_set_while_live(): void
    {
        $board = Livewire::test(QueueBoard::class, ['session' => $this->session])->call('openScoreEditor');
        app(LiveSessionService::class)->end($this->owner, $this->session);

        $board->set('scoreWins', '50')->call('saveScore')->assertHasErrors(['queue']);
        $this->assertSame(0, $this->session->refresh()->wins);
    }

    public function test_service_rejects_out_of_range_scores(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(QueueService::class)->setScore($this->session, 10_000, 0);
    }
}
