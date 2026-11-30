<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Phase-1 item 1: make the visit -> caregiver story coherent.
 *
 * On the client Visits/Schedule tab, when the client has NO current caregiver
 * but the most-recent caregiver assignment has ended, render a context banner
 * naming the former caregiver + coverage window, so the completed visits below
 * no longer read as "orphaned" next to a "needs caregiver" header.
 *
 * Uses inline @php(...) directives and a SINGLE @if/@endif — no inline @if,
 * because Blade drops an @if that is directly adjacent to a compiled @endif.
 * Scoped to schedule.blade.php (client-only wrapper); employee view untouched.
 */
class NarrativeVisitsContextSeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $f = base_path('resources/views/pages/clients/tabs/schedule.blade.php');
        $s = file_get_contents($f);

        if (str_contains($s, '$__cgFormer')) {
            $this->command?->info('Banner already present — nothing to do.');

            return;
        }

        $banner = <<<'BLADE'
@php($__cgCurrent = $client->primary_caregiver)
    @php($__cgLast = $__cgCurrent ? null : $client->caregiverAssignments->sortByDesc('assigned_since')->first())
    @php($__cgFormer = ($__cgLast && ($__cgLast->status === 'Ended' || ($__cgLast->ended_at && $__cgLast->ended_at->isPast()))) ? $__cgLast->employee : null)
    @php($__cgSince = ($__cgFormer && $__cgLast->assigned_since) ? $__cgLast->assigned_since->format('M j, Y') : '')
    @php($__cgEnd = ($__cgFormer && $__cgLast->ended_at) ? $__cgLast->ended_at->format('M j, Y') : '')
    @if($__cgFormer)
        <div class="mb-4 flex items-start gap-3 rounded-xl border border-[#fde68a] bg-[#fffbeb] px-4 py-3">
            <svg class="w-5 h-5 flex-none mt-0.5 text-[#d97706]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
            </svg>
            <div class="text-[13px] leading-relaxed text-[#92400e]">
                <span class="font-bold">Caregiver assignment ended.</span>
                {{ trim($__cgFormer->first_name.' '.$__cgFormer->last_name) }} covered {{ $client->first_name }}{{ $__cgSince ? ' from '.$__cgSince : '' }}{{ $__cgEnd ? ' through '.$__cgEnd : '' }}.
                The completed visits below are from that assignment — <a href="?tab=caregiver" class="font-semibold underline text-[#b45309] hover:text-[#92400e]">assign a new caregiver</a> to resume care.
            </div>
        </div>
    @endif


BLADE;

        $s = $this->rep(
            $s,
            '    <x-schedule.ledger',
            '    '.$banner.'<x-schedule.ledger'
        );

        file_put_contents($f, $s);

        $this->command?->info("Applied {$this->applied} change(s).");
        if ($this->missed) {
            $this->command?->warn('MISSED '.count($this->missed).':');
            foreach ($this->missed as $m) {
                $this->command?->warn('   - '.$m);
            }
        }
    }

    private function rep(string $haystack, string $search, string $replace): string
    {
        if (strpos($haystack, $search) !== false) {
            $this->applied++;

            return str_replace($search, $replace, $haystack);
        }
        $this->missed[] = substr($search, 0, 50);

        return $haystack;
    }
}
