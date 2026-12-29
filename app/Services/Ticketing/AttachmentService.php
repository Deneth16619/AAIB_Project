<?php

namespace App\Services\Ticketing;

use App\Models\Ticketing\Ticket;
use App\Models\Ticketing\TicketComment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Files get random names on a private disk and leave it only through AttachmentController::show(). */
class AttachmentService
{
    /**
     * Checks every file before anything is saved. The browser's own MIME type is never trusted.
     *
     * @param  list<UploadedFile>  $files
     */
    public function check(array $files): void
    {
        $max = config('ticketing.attachments.max_files');
        if (count($files) > $max) {
            $this->refuse("Attach at most $max files at a time.");
        }
        foreach ($files as $file) {
            $this->checkOne($file);
        }
    }

    /**
     * Call inside the transaction, after check(). Written paths are added to $written so that
     * the caller can delete them again when the transaction fails.
     */
    public function store(array $files, Ticket $ticket, User $user, ?TicketComment $comment, array &$written): void
    {
        foreach ($files as $file) {
            $extension = strtolower($file->getClientOriginalExtension());
            $path = $file->storeAs('tickets/'.date('Y/m'), Str::random(40).'.'.$extension, $this->disk());
            if ($path === false) {
                throw new RuntimeException('The attachment could not be written to storage.');
            }
            $written[] = $path;

            $ticket->attachments()->create([
                'comment_id' => $comment?->id,
                'uploaded_by' => $user->id,
                'original_name' => $this->cleanName($file),
                'stored_path' => $path,
                'mime_type' => config("ticketing.attachments.types.$extension")[0],
                'size_bytes' => $file->getSize(),
                'sha256' => hash_file('sha256', $file->getRealPath()),
                'is_internal' => (bool) $comment?->is_internal,
            ]);
        }
    }

    public function discard(array $written): void
    {
        Storage::disk($this->disk())->delete($written);
    }

    private function checkOne(UploadedFile $file): void
    {
        $name = $this->cleanName($file);
        $types = config('ticketing.attachments.types');
        $limit = config('ticketing.attachments.max_kilobytes');

        if (! $file->isValid()) {
            $this->refuse("“{$name}” could not be uploaded. It may be larger than the server allows.");
        }
        $extension = strtolower($file->getClientOriginalExtension());
        if (! isset($types[$extension])) {
            $this->refuse("“{$name}” is not an accepted file type. Use ".strtoupper(implode(', ', array_keys($types))).'.');
        }
        if ($file->getSize() === 0) {
            $this->refuse("“{$name}” is empty.");
        }
        if ($file->getSize() > $limit * 1024) {
            $this->refuse("“{$name}” is larger than ".round($limit / 1024, 1).' MB.');
        }

        $mime = (string) $file->getMimeType();
        $matches = in_array($mime, $types[$extension], true)
            && (! str_starts_with($mime, 'image/') || @getimagesize($file->getRealPath()) !== false);

        if ($matches && in_array($extension, ['docx', 'xlsx'], true)) {
            // Entry names in a ZIP are never compressed, so they can be found without the zip extension.
            $content = (string) file_get_contents($file->getRealPath());
            $matches = str_contains($content, $extension === 'docx' ? 'word/document.xml' : 'xl/workbook.xml');
            if (stripos($content, 'vbaProject.bin') !== false) {
                $this->refuse("“{$name}” contains macros and cannot be attached.");
            }
        }
        if (! $matches) {
            $this->refuse("The content of “{$name}” does not match its file type.");
        }
    }

    private function cleanName(UploadedFile $file): string
    {
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F"<>:|?*%]+/u', '_', $name)) ?: 'file';

        return mb_strlen($name) > 150 ? mb_substr($name, 0, 140).'.'.mb_substr($file->getClientOriginalExtension(), 0, 8) : $name;
    }

    private function disk(): string
    {
        return config('ticketing.attachments.disk');
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['attachments' => $message]);
    }
}
