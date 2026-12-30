<?php

namespace App\Support;

use App\Models\Folder;
use App\Models\Invoice;
use App\Models\User;

/**
 * The folder Finance/Invoices/{invoice number}, created on first use (tracker-2-phase4-directories,
 * requirement 11.2). Finance and Invoices are Managers only.
 */
class InvoiceFolders
{
    public function for(Invoice $invoice, User $user): Folder
    {
        $finance = $this->child(null, 'Finance', $user, true);
        $invoices = $this->child($finance, 'Invoices', $user, true);

        return $this->child($invoices, $invoice->number, $user, false);
    }

    public function find(Invoice $invoice): ?Folder
    {
        $finance = Folder::whereNull('parent_id')->where('name_key', 'finance')->first();
        $invoices = $finance ? Folder::where('parent_id', $finance->id)->where('name_key', 'invoices')->first() : null;

        return $invoices ? Folder::where('parent_id', $invoices->id)->where('name_key', mb_strtolower($invoice->number))->first() : null;
    }

    private function child(?Folder $parent, string $name, User $user, bool $managersOnly): Folder
    {
        $folder = Folder::firstOrCreate(
            ['parent_id' => $parent?->id, 'name_key' => mb_strtolower($name)],
            ['name' => $name, 'managers_only' => $managersOnly, 'created_by' => $user->id],
        );
        if ($managersOnly && ! $folder->managers_only) {
            $folder->forceFill(['managers_only' => true])->save();
        }
        app(DirectoryAccess::class)->refresh();

        return $folder;
    }
}
