<?php

namespace App\Services;

use App\Models\Member;
use App\Models\MemberNominee;
use App\Models\NomineeDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class NomineeService
{
    public function __construct(
        protected NotificationService $notificationService
    ){}

    public function create(
        Member $member,
        array $data,
        int $userId,
        ?UploadedFile $photo=null,
        ?UploadedFile $identityDocument=null
    ): MemberNominee{
        $photoPath=$photo
            ?$photo->store(
                "nominees/{$member->id}/photos",
                'local'
            )
            :null;

        try{
            $nominee=DB::transaction(function()use(
                $member,
                $data,
                $userId,
                $photoPath,
                $identityDocument
            ){
                $member=Member::query()
                    ->whereKey($member->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if(in_array(
                    $member->status,
                    ['rejected','exited','deceased'],
                    true
                )){
                    throw ValidationException::withMessages([
                        'member_id'=>[
                            'This member cannot have new nominees.'
                        ]
                    ]);
                }

                $allocation=round(
                    (float)$data['allocation_percentage'],
                    2
                );

                $priority=(int)($data['priority']??1);

                // A single nominee may hold anywhere from 0.01% to 100%.
                // validateAllocation() only rejects the request when the
                // sum of a member's ACTIVE nominees would exceed 100% —
                // it does not require the total to reach 100%.
                $this->validateAllocation(
                    $member,
                    $allocation
                );

                if(($data['is_active']??true)){
                    $this->validatePriority(
                        $member,
                        $priority
                    );
                }

                $nominee=MemberNominee::create([
                    'member_id'=>$member->id,
                    'name'=>trim($data['name']),
                    'relationship'=>trim($data['relationship']),
                    'father_or_husband_name'=>$data['father_or_husband_name']??null,
                    'mother_name'=>$data['mother_name']??null,
                    'phone'=>$data['phone']??null,
                    'identity_type'=>$data['identity_type']??null,
                    'identity_number'=>$data['identity_number']??null,
                    'date_of_birth'=>$data['date_of_birth']??null,
                    'gender'=>$data['gender']??null,
                    'profession'=>$data['profession']??null,
                    'address'=>$data['address']??null,
                    'permanent_address'=>$data['permanent_address']??null,
                    'photo'=>$photoPath,
                    'allocation_percentage'=>$allocation,
                    'priority'=>$priority,
                    'is_active'=>$data['is_active']??true,
                    'verification_status'=>'unverified',
                    'notes'=>$data['notes']??null,
                    'created_by'=>$userId,
                    'updated_by'=>$userId
                ]);

                if($identityDocument){
                    $this->uploadDocument(
                        $nominee,
                        $identityDocument,
                        $data['identity_type']??'identity',
                        $userId
                    );
                }

                $this->forgetCaches($member->id);

                return $nominee;
            });
        }catch(\Throwable $e){
            if($photoPath){
                Storage::disk('local')->delete($photoPath);
            }

            throw $e;
        }

        return $this->freshNominee($nominee);
    }

    public function update(
        MemberNominee $nominee,
        array $data,
        int $userId,
        ?UploadedFile $photo=null,
        ?UploadedFile $identityDocument=null
    ): MemberNominee{
        $newPhotoPath=$photo
            ?$photo->store(
                "nominees/{$nominee->member_id}/photos",
                'local'
            )
            :null;

        $oldPhotoPath=null;

        try{
            $nominee=DB::transaction(function()use(
                $nominee,
                $data,
                $userId,
                $newPhotoPath,
                $identityDocument,
                &$oldPhotoPath
            ){
                $nominee=MemberNominee::query()
                    ->whereKey($nominee->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $member=Member::query()
                    ->whereKey($nominee->member_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $allocation=round(
                    (float)($data['allocation_percentage']
                        ??$nominee->allocation_percentage),
                    2
                );

                $priority=(int)($data['priority']
                    ??$nominee->priority);

                $isActive=array_key_exists('is_active',$data)
                    ?(bool)$data['is_active']
                    :$nominee->is_active;

                if($isActive){
                    $this->validateAllocation(
                        $member,
                        $allocation,
                        $nominee->id
                    );

                    $this->validatePriority(
                        $member,
                        $priority,
                        $nominee->id
                    );
                }

                $verificationSensitiveFields=[
                    'name',
                    'relationship',
                    'identity_type',
                    'identity_number',
                    'date_of_birth',
                    'allocation_percentage'
                ];

                $requiresReverification=false;

                foreach($verificationSensitiveFields as $field){
                    if(
                        array_key_exists($field,$data)&&
                        $this->verificationValue(
                            $field,
                            $nominee->{$field}
                        )!==$this->verificationValue(
                            $field,
                            $data[$field]
                        )
                    ){
                        $requiresReverification=true;
                        break;
                    }
                }

                $oldPhotoPath=$nominee->photo;

                $nominee->fill([
                    'name'=>isset($data['name'])
                        ?trim($data['name'])
                        :$nominee->name,

                    'relationship'=>isset($data['relationship'])
                        ?trim($data['relationship'])
                        :$nominee->relationship,

                    'phone'=>$data['phone']
                        ??$nominee->phone,

                    'identity_type'=>$data['identity_type']
                        ??$nominee->identity_type,

                    'identity_number'=>$data['identity_number']
                        ??$nominee->identity_number,

                    'date_of_birth'=>$data['date_of_birth']
                        ??$nominee->date_of_birth,

                    'father_or_husband_name'=>$data['father_or_husband_name']
                        ??$nominee->father_or_husband_name,

                    'mother_name'=>$data['mother_name']
                        ??$nominee->mother_name,

                    'gender'=>$data['gender']
                        ??$nominee->gender,

                    'profession'=>$data['profession']
                        ??$nominee->profession,

                    'address'=>$data['address']
                        ??$nominee->address,

                    'permanent_address'=>$data['permanent_address']
                        ??$nominee->permanent_address,

                    'photo'=>$newPhotoPath
                        ?:$nominee->photo,

                    'allocation_percentage'=>$allocation,
                    'priority'=>$priority,
                    'is_active'=>$isActive,

                    'notes'=>$data['notes']
                        ??$nominee->notes,

                    'updated_by'=>$userId
                ]);

                if(
                    ($requiresReverification||$identityDocument)&&
                    $nominee->verification_status==='verified'
                ){
                    $nominee->verification_status='pending';
                    $nominee->verified_by=null;
                    $nominee->verified_at=null;
                    $nominee->verification_note=null;
                    $nominee->rejection_reason=null;
                }

                $nominee->save();

                if($identityDocument){
                    $this->uploadDocument(
                        $nominee,
                        $identityDocument,
                        $data['identity_type']
                            ??$nominee->identity_type
                            ??'identity',
                        $userId
                    );
                }

                $this->forgetCaches($member->id);

                return $nominee;
            });
        }catch(\Throwable $e){
            if($newPhotoPath){
                Storage::disk('local')->delete($newPhotoPath);
            }

            throw $e;
        }

        if(
            $newPhotoPath&&
            $oldPhotoPath&&
            $oldPhotoPath!==$newPhotoPath
        ){
            foreach(['local','public'] as $disk){
                if(Storage::disk($disk)->exists($oldPhotoPath)){
                    Storage::disk($disk)->delete($oldPhotoPath);
                }
            }
        }

        return $this->freshNominee($nominee);
    }

    public function submitForVerification(
        MemberNominee $nominee,
        int $userId
    ): MemberNominee{
        return DB::transaction(function()use(
            $nominee,
            $userId
        ){
            $nominee=MemberNominee::query()
                ->whereKey($nominee->id)
                ->lockForUpdate()
                ->firstOrFail();

            if(!$nominee->is_active){
                throw ValidationException::withMessages([
                    'nominee'=>[
                        'Inactive nominee cannot be submitted for verification.'
                    ]
                ]);
            }

            if(
                !$nominee->identity_type||
                !$nominee->identity_number
            ){
                throw ValidationException::withMessages([
                    'identity_number'=>[
                        'Identity type and identity number are required before verification.'
                    ]
                ]);
            }

            if($nominee->verification_status==='verified'){
                return $this->freshNominee($nominee);
            }

            $nominee->update([
                'verification_status'=>'pending',
                'verified_by'=>null,
                'verified_at'=>null,
                'verification_note'=>null,
                'rejection_reason'=>null,
                'updated_by'=>$userId
            ]);

            $this->forgetCaches($nominee->member_id);

            return $this->freshNominee($nominee);
        });
    }

    public function verify(
        MemberNominee $nominee,
        ?string $note,
        int $userId
    ): MemberNominee{
        return DB::transaction(function()use(
            $nominee,
            $note,
            $userId
        ){
            $nominee=MemberNominee::query()
                ->whereKey($nominee->id)
                ->lockForUpdate()
                ->firstOrFail();

            if(!$nominee->is_active){
                throw ValidationException::withMessages([
                    'nominee'=>[
                        'Inactive nominee cannot be verified.'
                    ]
                ]);
            }

            if(
                !$nominee->identity_type||
                !$nominee->identity_number
            ){
                throw ValidationException::withMessages([
                    'identity_number'=>[
                        'Nominee identity information is incomplete.'
                    ]
                ]);
            }

            $nominee->update([
                'verification_status'=>'verified',
                'verified_by'=>$userId,
                'verified_at'=>now(),
                'verification_note'=>$note,
                'rejection_reason'=>null,
                'updated_by'=>$userId
            ]);

            $this->notifyMember(
                $nominee,
                'Nominee Verified',
                "{$nominee->name} has been verified as your nominee.",
                'success',
                $userId
            );

            $this->forgetCaches($nominee->member_id);

            return $this->freshNominee($nominee);
        });
    }

    public function rejectVerification(
        MemberNominee $nominee,
        string $reason,
        int $userId
    ): MemberNominee{
        return DB::transaction(function()use(
            $nominee,
            $reason,
            $userId
        ){
            $nominee=MemberNominee::query()
                ->whereKey($nominee->id)
                ->lockForUpdate()
                ->firstOrFail();

            $reason=trim($reason);

            if($reason===''){
                throw ValidationException::withMessages([
                    'rejection_reason'=>[
                        'Rejection reason is required.'
                    ]
                ]);
            }

            $nominee->update([
                'verification_status'=>'rejected',
                'verified_by'=>$userId,
                'verified_at'=>now(),
                'verification_note'=>null,
                'rejection_reason'=>$reason,
                'updated_by'=>$userId
            ]);

            $this->notifyMember(
                $nominee,
                'Nominee Verification Rejected',
                "{$nominee->name}'s nominee verification was rejected.",
                'warning',
                $userId
            );

            $this->forgetCaches($nominee->member_id);

            return $this->freshNominee($nominee);
        });
    }

    public function toggleActive(
        MemberNominee $nominee,
        bool $active,
        int $userId
    ): MemberNominee{
        return DB::transaction(function()use(
            $nominee,
            $active,
            $userId
        ){
            $nominee=MemberNominee::query()
                ->whereKey($nominee->id)
                ->lockForUpdate()
                ->firstOrFail();

            if($active){
                $member=Member::query()
                    ->whereKey($nominee->member_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->validateAllocation(
                    $member,
                    (float)$nominee->allocation_percentage,
                    $nominee->id
                );

                $this->validatePriority(
                    $member,
                    (int)$nominee->priority,
                    $nominee->id
                );
            }

            $nominee->update([
                'is_active'=>$active,
                'updated_by'=>$userId
            ]);

            $this->forgetCaches($nominee->member_id);

            return $this->freshNominee($nominee);
        });
    }

    public function delete(
        MemberNominee $nominee,
        int $userId
    ): void{
        DB::transaction(function()use(
            $nominee,
            $userId
        ){
            $nominee=MemberNominee::query()
                ->whereKey($nominee->id)
                ->lockForUpdate()
                ->firstOrFail();

            $memberId=$nominee->member_id;
            $photoPath=$nominee->photo;

            $documents=NomineeDocument::query()
                ->where('member_nominee_id',$nominee->id)
                ->lockForUpdate()
                ->get(['id','file_path']);

            $paths=$documents
                ->pluck('file_path')
                ->filter()
                ->values()
                ->all();

            foreach($documents as $document){
                $document->delete();
            }

            $nominee->update([
                'is_active'=>false,
                'updated_by'=>$userId
            ]);

            $nominee->delete();

            DB::afterCommit(function()use($paths,$photoPath){
                foreach($paths as $path){
                    foreach(['local','public'] as $disk){
                        if(Storage::disk($disk)->exists($path)){
                            Storage::disk($disk)->delete($path);
                        }
                    }
                }

                if($photoPath){
                    foreach(['local','public'] as $disk){
                        if(Storage::disk($disk)->exists($photoPath)){
                            Storage::disk($disk)->delete($photoPath);
                        }
                    }
                }
            });

            $this->forgetCaches($memberId);
        });
    }

    public function uploadDocument(
        MemberNominee $nominee,
        UploadedFile $file,
        string $documentType,
        int $userId
    ): NomineeDocument{
        $filename=
            bin2hex(random_bytes(16)).
            '.'.
            strtolower($file->getClientOriginalExtension());

        $path=$file->storeAs(
            "nominees/{$nominee->member_id}/{$nominee->id}",
            $filename,
            'local'
        );

        try{
            return DB::transaction(function()use(
                $nominee,$file,$documentType,$userId,$path
            ){
                $nominee=MemberNominee::query()
                    ->whereKey($nominee->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $document=NomineeDocument::create([
                    'member_nominee_id'=>$nominee->id,
                    'document_type'=>$documentType,
                    'file_path'=>$path,
                    'original_name'=>$file->getClientOriginalName(),
                    'mime_type'=>$file->getMimeType(),
                    'file_size'=>$file->getSize(),
                    'uploaded_by'=>$userId
                ]);

                if($nominee->verification_status==='verified'){
                    $nominee->update([
                        'verification_status'=>'pending',
                        'verified_by'=>null,
                        'verified_at'=>null,
                        'verification_note'=>null,
                        'rejection_reason'=>null,
                        'updated_by'=>$userId
                    ]);
                }

                $this->forgetCaches($nominee->member_id);

                return $document->fresh('uploader:id,name');
            });
        }catch(\Throwable $e){
            Storage::disk('local')->delete($path);
            throw $e;
        }
    }

    public function removeDocument(
        NomineeDocument $document,
        int $userId
    ): void{
        DB::transaction(function()use(
            $document,
            $userId
        ){
            $document=NomineeDocument::query()
                ->with('nominee')
                ->whereKey($document->id)
                ->lockForUpdate()
                ->firstOrFail();

            $memberId=$document->nominee->member_id;

            $path=$document->file_path;

            $document->delete();

            DB::afterCommit(function()use($path){
                if(!$path){
                    return;
                }

                foreach(['local','public'] as $disk){
                    if(Storage::disk($disk)->exists($path)){
                        Storage::disk($disk)->delete($path);
                    }
                }
            });

            if(
                $document->nominee->verification_status==='verified'
            ){
                $document->nominee->update([
                    'verification_status'=>'pending',
                    'verified_by'=>null,
                    'verified_at'=>null,
                    'verification_note'=>null,
                    'rejection_reason'=>null,
                    'updated_by'=>$userId
                ]);
            }

            $this->forgetCaches($memberId);
        });
    }

    public function memberNomineesPaginated(
        Member $member,
        ?string $verificationStatus=null,
        int $perPage=10
    ){
        $perPage=max(5,min($perPage,50));

        return $member->nominees()
            ->with([
                'verifier:id,name',
                'documents.uploader:id,name'
            ])
            ->when(
                $verificationStatus,
                fn($query)=>$query->where(
                    'verification_status',
                    $verificationStatus
                )
            )
            ->orderBy('priority')
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function summary(Member $member): array
    {
        return Cache::remember(
            "nominees:member:{$member->id}:summary",
            now()->addMinutes(5),
            function()use($member){
                $query=$member->nominees()
                    ->where('is_active',true);

                $allocation=round(
                    (float)(clone $query)
                        ->sum('allocation_percentage'),
                    2
                );

                return[
                    'total'=>(clone $query)->count(),
                    'verified'=>(clone $query)
                        ->where(
                            'verification_status',
                            'verified'
                        )
                        ->count(),

                    'pending'=>(clone $query)
                        ->where(
                            'verification_status',
                            'pending'
                        )
                        ->count(),

                    'allocation_total'=>$allocation,
                    'allocation_remaining'=>max(
                        0,
                        round(100-$allocation,2)
                    ),

                    'allocation_complete'=>
                        abs($allocation-100)<0.009,

                    'next_priority'=>
                        ((int)(clone $query)->max('priority'))+1
                ];
            }
        );
    }

    public function documentDisk(
        NomineeDocument $document
    ): ?string{
        if(!$document->file_path){
            return null;
        }

        foreach(['local','public'] as $disk){
            if(Storage::disk($disk)->exists($document->file_path)){
                return $disk;
            }
        }

        return null;
    }

    protected function verificationValue(
        string $field,
        mixed $value
    ): string{
        if($value===null||$value===''){
            return '';
        }

        if($field==='date_of_birth'){
            return $value instanceof \DateTimeInterface
                ?$value->format('Y-m-d')
                :(string)$value;
        }

        if($field==='allocation_percentage'){
            return number_format(
                round((float)$value,2),
                2,
                '.',
                ''
            );
        }

        return trim((string)$value);
    }

    protected function validateAllocation(
        Member $member,
        float $newAllocation,
        ?int $ignoreId=null
    ): void{
        if(
            $newAllocation<=0||
            $newAllocation>100
        ){
            throw ValidationException::withMessages([
                'allocation_percentage'=>[
                    'Allocation must be greater than 0 and not more than 100%.'
                ]
            ]);
        }

        $existing=(float)$member->nominees()
            ->where('is_active',true)
            ->when(
                $ignoreId,
                fn($q)=>$q->whereKeyNot($ignoreId)
            )
            ->lockForUpdate()
            ->sum('allocation_percentage');

        if(round($existing+$newAllocation,2)>100){
            $remaining=max(
                0,
                round(100-$existing,2)
            );

            throw ValidationException::withMessages([
                'allocation_percentage'=>[
                    "Total nominee allocation cannot exceed 100%. Remaining allocation is {$remaining}%."
                ]
            ]);
        }
    }

    protected function validatePriority(
        Member $member,
        int $priority,
        ?int $ignoreId=null
    ): void{
        if($priority<1){
            throw ValidationException::withMessages([
                'priority'=>[
                    'Priority must be at least 1.'
                ]
            ]);
        }

        $exists=$member->nominees()
            ->where('is_active',true)
            ->where('priority',$priority)
            ->when(
                $ignoreId,
                fn($q)=>$q->whereKeyNot($ignoreId)
            )
            ->exists();

        if($exists){
            throw ValidationException::withMessages([
                'priority'=>[
                    "Another active nominee already has priority {$priority}."
                ]
            ]);
        }
    }

    protected function notifyMember(
        MemberNominee $nominee,
        string $title,
        string $message,
        string $type,
        int $senderId
    ): void{
        $nominee->loadMissing('member.user');

        $userId=$nominee->member?->user_id;

        if(!$userId){
            return;
        }

        DB::afterCommit(function()use(
            $title,
            $message,
            $type,
            $senderId,
            $userId
        ){
            $this->notificationService->sendSystem([
                'title'=>$title,
                'message'=>$message,
                'type'=>$type,
                'audience_type'=>'users',
                'user_ids'=>[$userId],
                'action_url'=>route('member.nominees'),
                'sent_by'=>$senderId
            ]);
        });
    }

    protected function freshNominee(
        MemberNominee $nominee
    ): MemberNominee{
        return $nominee->fresh([
            'member.user:id,name,email',
            'verifier:id,name',
            'creator:id,name',
            'documents'=>fn($q)=>$q
                ->with('uploader:id,name')
                ->latest()
        ]);
    }

    protected function forgetCaches(int $memberId): void
    {
        Cache::forget(
            "nominees:member:{$memberId}:summary"
        );
    }
}