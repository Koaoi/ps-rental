<?php

namespace App\Services;

use App\Models\Member;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MemberService
{
    public function __construct(private ActivityLogger $log) {}

    /** $data['whatsapp'] sudah ternormalisasi oleh FormRequest. */
    public function register(array $data, string $source, ?User $actor = null): Member
    {
        try {
            return DB::transaction(function () use ($data, $source, $actor) {
                $member = Member::create([
                    'name' => $data['name'],
                    'whatsapp' => $data['whatsapp'],
                    'email' => $data['email'] ?? null,
                    'birth_date' => $data['birth_date'] ?? null,
                    'source' => $source,
                    'registered_by' => $actor?->id,
                ]);

                $member->forceFill([
                    'member_code' => 'MBR-'.str_pad((string) $member->id, 6, '0', STR_PAD_LEFT),
                ])->save();

                $this->log->record('member.registered', $member, [
                    'source' => $source,
                    'code' => $member->member_code,
                ], $actor);

                return $member;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['whatsapp' => 'Nomor WhatsApp sudah terdaftar.']);
        }
    }

    public function update(Member $member, array $data, ?User $actor = null): Member
    {
        try {
            $member->fill($data)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['whatsapp' => 'Nomor WhatsApp sudah terdaftar.']);
        }

        $this->log->record('member.updated', $member, $member->getChanges(), $actor);

        return $member;
    }
}