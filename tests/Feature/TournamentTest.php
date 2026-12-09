<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TournamentTest extends TestCase
{
    use RefreshDatabase;

    public function test_tournament_page_renders_successfully(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('Play it Forward');
        $response->assertSee('Boys Tournament');
        $response->assertSee('Girls Tournament');
    }

    public function test_tournament_api_returns_state(): void
    {
        $response = $this->getJson('/api/tournament/state');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'title',
                'state' => [
                    'settings' => [
                        'title',
                        'startTime',
                        'playTimeMinutes',
                        'breakTimeMinutes',
                        'pitches',
                        'pointsWin',
                        'pointsDraw',
                        'pointsLoss',
                        'boys' => ['groupsCount', 'format', 'rounds', 'qualifyPerGroup'],
                        'girls' => ['groupsCount', 'format', 'rounds', 'qualifyPerGroup'],
                    ],
                    'boysTeams',
                    'girlsTeams',
                    'boysMatches',
                    'girlsMatches',
                    'boysKnockout',
                    'girlsKnockout',
                ],
            ]);

        $this->assertEmpty($response->json('state.boysTeams'));
        $this->assertEmpty($response->json('state.girlsTeams'));
        $this->assertEmpty($response->json('state.boysMatches'));
        $this->assertEmpty($response->json('state.girlsMatches'));
    }

    public function test_verify_pin_fails_with_wrong_pin(): void
    {
        $response = $this->postJson('/api/tournament/verify-pin', [
            'pin' => '0000',
        ]);

        $response->assertStatus(401);
    }

    public function test_verify_pin_succeeds_with_correct_pin(): void
    {
        $response = $this->postJson('/api/tournament/verify-pin', [
            'pin' => '1234',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);
    }

    public function test_admin_can_update_state(): void
    {
        $stateResponse = $this->getJson('/api/tournament/state');
        $state = $stateResponse->json('state');

        // Add teams and a match, then set score
        $state['boysTeams'] = [
            ['id' => 'b1', 'name' => 'Lions', 'group' => 'G1', 'seed' => 1],
            ['id' => 'b2', 'name' => 'Tigers', 'group' => 'G1', 'seed' => 2],
        ];
        $state['boysMatches'] = [
            [
                'id' => 'boys_G1_m1',
                'division' => 'boys',
                'group' => 'G1',
                'round' => 1,
                'matchNumber' => 1,
                'homeId' => 'b1',
                'awayId' => 'b2',
                'homeScore' => 3,
                'awayScore' => 1,
                'status' => 'completed',
            ],
        ];

        $updateResponse = $this->postJson('/api/tournament/state', [
            'pin' => '1234',
            'state' => $state,
        ]);

        $updateResponse->assertStatus(200)
            ->assertJson(['success' => true]);

        $checkResponse = $this->getJson('/api/tournament/state');
        $this->assertEquals(3, $checkResponse->json('state.boysMatches.0.homeScore'));
        $this->assertEquals(1, $checkResponse->json('state.boysMatches.0.awayScore'));
        $this->assertEquals('completed', $checkResponse->json('state.boysMatches.0.status'));
    }

    public function test_admin_can_change_pin(): void
    {
        $response = $this->postJson('/api/tournament/change-pin', [
            'current_pin' => '1234',
            'new_pin' => '5678',
        ]);

        $response->assertStatus(200);

        // Old PIN no longer works
        $failResponse = $this->postJson('/api/tournament/verify-pin', ['pin' => '1234']);
        $failResponse->assertStatus(401);

        // New PIN works
        $successResponse = $this->postJson('/api/tournament/verify-pin', ['pin' => '5678']);
        $successResponse->assertStatus(200);
    }

    public function test_admin_can_customize_rosters_rounds_and_play_time(): void
    {
        $state = $this->getJson('/api/tournament/state')->json('state');

        $state['settings']['title'] = 'Custom Cup 2026';
        $state['settings']['playTimeMinutes'] = 20;
        $state['settings']['breakTimeMinutes'] = 10;
        $state['settings']['pitches'] = 2;
        $state['settings']['boys']['groupsCount'] = 3;
        $state['settings']['boys']['format'] = 'round_robin';
        $state['settings']['boys']['rounds'] = 2;

        $state['boysTeams'][] = [
            'id' => 'b_custom_11',
            'name' => 'Custom Falcons',
            'group' => 'G3',
            'seed' => 11,
        ];

        $updateResponse = $this->postJson('/api/tournament/state', [
            'pin' => '1234',
            'state' => $state,
        ]);

        $updateResponse->assertStatus(200)
            ->assertJson(['success' => true]);

        $checkResponse = $this->getJson('/api/tournament/state');
        $this->assertEquals('Custom Cup 2026', $checkResponse->json('title'));
        $this->assertEquals(20, $checkResponse->json('state.settings.playTimeMinutes'));
        $this->assertEquals(2, $checkResponse->json('state.settings.pitches'));
        $this->assertEquals('round_robin', $checkResponse->json('state.settings.boys.format'));
        $this->assertEquals(3, $checkResponse->json('state.settings.boys.groupsCount'));
        $this->assertCount(1, $checkResponse->json('state.boysTeams'));
    }
}

