<?php

namespace Tests\Feature;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Filament\Resources\Inquiries\InquiryResource;
use App\Filament\Resources\Inquiries\Pages\ListInquiries;
use App\Filament\Resources\Inquiries\Pages\ViewInquiry;
use App\Filament\Resources\Inquiries\RelationManagers\NotesRelationManager;
use App\Models\Inquiry;
use App\Models\InquiryNote;
use App\Models\InquiryProduct;
use App\Models\Product;
use App\Models\User;
use App\Services\InquiryManager;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\DatabaseTestCase;

class InquiryManagementTest extends DatabaseTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');
        $this->admin = User::factory()->create(['name' => 'Primary Admin', 'is_admin' => true]);
        $this->actingAs($this->admin);
    }

    private function createInquiry(array $attributes = [], ?InquiryStatus $status = null): Inquiry
    {
        $inquiry = Inquiry::factory()->create($attributes);

        if ($status !== null && $status !== InquiryStatus::New) {
            $inquiry->status = $status;
            $inquiry->save();
        }

        return $inquiry->refresh();
    }

    private function viewPage(Inquiry $inquiry)
    {
        return Livewire::test(ViewInquiry::class, ['record' => $inquiry->id]);
    }

    private function notesTable(Inquiry $inquiry)
    {
        return Livewire::test(NotesRelationManager::class, [
            'ownerRecord' => $inquiry,
            'pageClass' => ViewInquiry::class,
        ]);
    }

    public function test_empty_list_navigation_badge_and_new_inquiry_indicators(): void
    {
        $this->assertNull(InquiryResource::getNavigationBadge());
        $this->assertFalse(InquiryResource::canCreate());
        $this->get('/admin/inquiries/create')->assertNotFound();

        Livewire::test(ListInquiries::class)
            ->assertSeeText('No inquiries yet');

        $newOne = $this->createInquiry(['customer_name' => 'First Visitor']);
        $newTwo = $this->createInquiry(['customer_name' => 'Second Visitor']);
        $reviewed = $this->createInquiry(['customer_name' => 'Reviewed Visitor'], InquiryStatus::UnderReview);

        $this->assertSame('2', InquiryResource::getNavigationBadge());

        Livewire::test(ListInquiries::class)
            ->assertSeeText('2 new inquiries awaiting review.')
            ->assertCanSeeTableRecords([$newOne, $newTwo, $reviewed])
            ->assertSeeText($newOne->inquiry_reference)
            ->assertSeeText('New')
            ->assertSeeText('Under Review');

        app(InquiryManager::class)->updateStatus($newOne, InquiryStatus::Responded);
        $this->assertSame('1', InquiryResource::getNavigationBadge());

        Livewire::test(ListInquiries::class)
            ->assertSeeText('1 new inquiry awaiting review.');
    }

    public function test_search_and_filter_inquiries_by_reference_customer_email_company_type_and_status(): void
    {
        $product = Product::factory()->published()->create(['name' => 'Heavy Duty Liner']);

        $general = $this->createInquiry([
            'customer_name' => 'Alice Mendoza',
            'email' => 'alice@alpha.example.test',
            'company_name' => 'Alpha Supply Co',
        ], InquiryStatus::New);

        $quote = $this->createInquiry([
            'inquiry_type' => InquiryType::Quote->value,
            'customer_name' => 'Bruno Reyes',
            'email' => 'bruno@bravo.example.test',
            'company_name' => 'Bravo Logistics',
        ], InquiryStatus::Responded);
        $quote->inquiryProducts()->create(['product_id' => $product->id, 'requested_quantity' => '15']);

        $closed = $this->createInquiry([
            'customer_name' => 'Clara Santos',
            'email' => 'clara@charlie.example.test',
            'company_name' => null,
        ], InquiryStatus::Closed);

        Livewire::test(ListInquiries::class)
            ->assertCanSeeTableRecords([$general, $quote, $closed])
            ->assertSeeText($product->name)
            ->searchTable($quote->inquiry_reference)
            ->assertCanSeeTableRecords([$quote])->assertCanNotSeeTableRecords([$general, $closed])
            ->searchTable('Alice Mendoza')
            ->assertCanSeeTableRecords([$general])->assertCanNotSeeTableRecords([$quote, $closed])
            ->searchTable('clara@charlie.example.test')
            ->assertCanSeeTableRecords([$closed])->assertCanNotSeeTableRecords([$general, $quote])
            ->searchTable('Bravo Logistics')
            ->assertCanSeeTableRecords([$quote])->assertCanNotSeeTableRecords([$general, $closed])
            ->searchTable('no-such-inquiry')
            ->assertSeeText('No matching inquiries')
            ->searchTable('')
            ->filterTable('inquiry_type', InquiryType::Quote->value)
            ->assertCanSeeTableRecords([$quote])->assertCanNotSeeTableRecords([$general, $closed])
            ->filterTable('inquiry_type', InquiryType::General->value)
            ->assertCanSeeTableRecords([$general, $closed])->assertCanNotSeeTableRecords([$quote])
            ->resetTableFilters()
            ->filterTable('status', InquiryStatus::Responded->value)
            ->assertCanSeeTableRecords([$quote])->assertCanNotSeeTableRecords([$general, $closed])
            ->filterTable('status', InquiryStatus::Closed->value)
            ->assertCanSeeTableRecords([$closed])->assertCanNotSeeTableRecords([$general, $quote]);
    }

    public function test_sorting_and_pagination_of_inquiries(): void
    {
        $records = collect(range(1, 11))->map(function (int $i): Inquiry {
            $inquiry = Inquiry::factory()->create([
                'customer_name' => sprintf('Customer %02d', 12 - $i),
            ]);
            $timestamp = Carbon::now()->subDays($i);
            DB::table('inquiries')->where('id', $inquiry->id)->update([
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

            return $inquiry->refresh();
        });

        Livewire::test(ListInquiries::class)
            ->assertCanSeeTableRecords($records->take(10), inOrder: true)
            ->assertCanNotSeeTableRecords([$records->last()])
            ->call('gotoPage', 2)
            ->assertCanSeeTableRecords([$records->last()])
            ->call('gotoPage', 1)
            ->sortTable('created_at', 'asc')
            ->assertCanSeeTableRecords($records->reverse()->take(10), inOrder: true)
            ->sortTable('customer_name', 'asc')
            ->assertCanSeeTableRecords($records->reverse()->take(10), inOrder: true);
    }

    public function test_view_general_inquiry_displays_contact_message_timestamps_and_handles_no_products(): void
    {
        $inquiry = $this->createInquiry([
            'customer_name' => 'Dana Cruz',
            'email' => 'dana@example.test',
            'phone' => null,
            'company_name' => null,
            'message' => "First line of question.\nSecond line with details.",
        ]);

        $this->get("/admin/inquiries/{$inquiry->id}")
            ->assertOk()
            ->assertSeeText($inquiry->inquiry_reference)
            ->assertSeeText('Dana Cruz')
            ->assertSeeText('dana@example.test')
            ->assertSeeText('General Inquiry')
            ->assertSeeText('New')
            ->assertSeeText('None (General Inquiry)')
            ->assertSeeText('Not provided')
            ->assertSeeText('First line of question.')
            ->assertDontSeeText('Products and quantities requested by the customer.');
    }

    public function test_view_quote_request_displays_requested_products_quantities_units_and_notes(): void
    {
        $first = Product::factory()->published()->create(['name' => '33-Gallon Black Liner', 'sku' => 'LINER-33B']);
        $second = Product::factory()->published()->create(['name' => '55-Gallon Clear Liner', 'sku' => null]);

        $quote = $this->createInquiry([
            'inquiry_type' => InquiryType::Quote->value,
            'customer_name' => 'Evan Lim',
            'email' => 'evan@example.test',
            'phone' => '+1 555-0101',
            'company_name' => 'Lim Facilities',
            'message' => 'Please share bulk availability for these two items.',
        ]);

        $quote->inquiryProducts()->createMany([
            [
                'product_id' => $first->id,
                'requested_quantity' => '12.500',
                'quantity_unit' => 'cases',
                'additional_notes' => 'Need heavy thickness if available.',
            ],
            [
                'product_id' => $second->id,
                'requested_quantity' => null,
                'quantity_unit' => null,
                'additional_notes' => null,
            ],
        ]);

        $this->get("/admin/inquiries/{$quote->id}")
            ->assertOk()
            ->assertSeeText($quote->inquiry_reference)
            ->assertSeeText('Quote Request')
            ->assertSeeText('2 products')
            ->assertSeeText('Evan Lim')
            ->assertSeeText('+1 555-0101')
            ->assertSeeText('Lim Facilities')
            ->assertSeeText('33-Gallon Black Liner')
            ->assertSeeText('LINER-33B')
            ->assertSeeText('12.5')
            ->assertSeeText('cases')
            ->assertSeeText('Need heavy thickness if available.')
            ->assertSeeText('55-Gallon Clear Liner')
            ->assertSeeText('Not specified');

        $this->assertSame('10', InquiryResource::formatQuantity('10.000'));
        $this->assertSame('2.5', InquiryResource::formatQuantity('2.500'));
        $this->assertSame('0.125', InquiryResource::formatQuantity('0.125'));
        $this->assertNull(InquiryResource::formatQuantity(null));
    }

    public function test_quote_without_product_lines_renders_empty_products_placeholder_safely(): void
    {
        $emptyQuote = $this->createInquiry([
            'inquiry_type' => InquiryType::Quote->value,
            'customer_name' => 'Empty Quote Sender',
        ]);

        $this->get("/admin/inquiries/{$emptyQuote->id}")
            ->assertOk()
            ->assertSeeText('No products attached')
            ->assertSeeText('No products are associated with this quote request.');
    }

    public function test_admin_can_update_inquiry_status_and_invalid_statuses_are_rejected(): void
    {
        $inquiry = $this->createInquiry();

        $this->viewPage($inquiry)
            ->callAction('updateStatus', data: ['status' => InquiryStatus::UnderReview->value])
            ->assertHasNoActionErrors()
            ->assertSeeText('Under Review')
            ->assertNotified('Status updated to Under Review');

        $this->assertSame(InquiryStatus::UnderReview, $inquiry->refresh()->status);
        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'under_review']);

        $this->viewPage($inquiry)
            ->callAction('updateStatus', data: ['status' => 'not_a_real_status'])
            ->assertHasActionErrors(['status']);

        $this->assertSame(InquiryStatus::UnderReview, $inquiry->refresh()->status);

        $this->viewPage($inquiry)
            ->callAction('updateStatus', data: ['status' => InquiryStatus::Closed->value])
            ->assertHasNoActionErrors()
            ->assertNotified('Status updated to Closed');

        $this->assertSame(InquiryStatus::Closed, $inquiry->refresh()->status);
        $this->assertDatabaseHas('inquiries', ['id' => $inquiry->id, 'status' => 'closed']);

        $this->expectException(ValidationException::class);
        app(InquiryManager::class)->updateStatus($inquiry, 'archived');
    }

    public function test_mark_as_responded_updates_status_timestamp_and_optionally_adds_private_note(): void
    {
        $inquiry = $this->createInquiry();
        $earlier = Carbon::now()->subHour();
        DB::table('inquiries')->where('id', $inquiry->id)->update([
            'created_at' => $earlier,
            'updated_at' => $earlier,
        ]);
        $inquiry->refresh();

        $this->viewPage($inquiry)
            ->assertActionVisible('markResponded')
            ->callAction('markResponded', data: ['note' => '  Replied by email with current catalog options.  '])
            ->assertHasNoActionErrors()
            ->assertSeeText('Responded')
            ->assertDispatched('inquiry-notes-updated')
            ->assertNotified('Inquiry marked as responded')
            ->assertActionHidden('markResponded');

        $inquiry->refresh();
        $this->assertSame(InquiryStatus::Responded, $inquiry->status);
        $this->assertTrue($inquiry->updated_at->gt($earlier));

        $note = $inquiry->notes()->sole();
        $this->assertSame('Replied by email with current catalog options.', $note->note);
        $this->assertTrue($note->user->is($this->admin));

        // Marking another inquiry as responded without a note succeeds and creates no note.
        $second = $this->createInquiry();
        $this->viewPage($second)
            ->callAction('markResponded', data: ['note' => str_repeat('a', 10001)])
            ->assertHasActionErrors(['note']);
        $this->assertSame(InquiryStatus::New, $second->refresh()->status);

        $this->viewPage($second)
            ->callAction('markResponded', data: ['note' => '   '])
            ->assertHasNoActionErrors()
            ->assertNotDispatched('inquiry-notes-updated');

        $this->assertSame(InquiryStatus::Responded, $second->refresh()->status);
        $this->assertDatabaseCount('inquiry_notes', 1);
    }

    public function test_internal_notes_display_chronologically_and_preserve_authorship_on_edit(): void
    {
        $secondAdmin = User::factory()->create(['name' => 'Second Admin', 'is_admin' => true]);
        $inquiry = $this->createInquiry();

        $this->notesTable($inquiry)
            ->assertSeeText('No internal notes yet')
            ->callAction(TestAction::make(CreateAction::getDefaultName())->table(), data: ['note' => '   '])
            ->assertHasActionErrors(['note'])
            ->fillForm(['note' => 'First review note'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $firstNote = $inquiry->notes()->sole();
        DB::table('inquiry_notes')->where('id', $firstNote->id)->update([
            'created_at' => Carbon::now()->subMinutes(20),
            'updated_at' => Carbon::now()->subMinutes(20),
        ]);
        $firstNote->refresh();

        $this->actingAs($secondAdmin);
        $this->notesTable($inquiry)
            ->callAction(TestAction::make(CreateAction::getDefaultName())->table(), data: ['note' => 'Second follow-up note'])
            ->assertHasNoActionErrors();

        $secondNote = InquiryNote::whereKeyNot($firstNote->id)->sole();
        DB::table('inquiry_notes')->where('id', $secondNote->id)->update([
            'created_at' => Carbon::now()->subMinutes(10),
            'updated_at' => Carbon::now()->subMinutes(10),
        ]);
        $secondNote->refresh();

        // Create a third note with the exact same timestamp as secondNote to verify id tie-breaker.
        $thirdNote = app(InquiryManager::class)->addNote($inquiry, ['note' => 'Third same-minute note']);
        DB::table('inquiry_notes')->where('id', $thirdNote->id)->update([
            'created_at' => $secondNote->created_at,
            'updated_at' => $secondNote->created_at,
        ]);
        $thirdNote->refresh();

        $this->notesTable($inquiry)
            ->assertCanSeeTableRecords([$firstNote, $secondNote, $thirdNote], inOrder: true)
            ->assertSeeText('Primary Admin')
            ->assertSeeText('Second Admin');

        // Second Admin edits Primary Admin's note: form pre-fills despite #[Visible(['id'])] and author stays Primary Admin.
        $this->notesTable($inquiry)
            ->mountAction(TestAction::make(EditAction::getDefaultName())->table($firstNote))
            ->assertSchemaStateSet(['note' => 'First review note'])
            ->fillForm(['note' => '   '])
            ->callMountedAction()
            ->assertHasActionErrors(['note'])
            ->fillForm(['note' => 'Updated first review note'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $firstNote->refresh();
        $this->assertSame('Updated first review note', $firstNote->note);
        $this->assertTrue($firstNote->user->is($this->admin));

        // Confirmed deletion removes only the chosen note.
        $this->notesTable($inquiry)
            ->mountAction(TestAction::make(DeleteAction::getDefaultName())->table($thirdNote))
            ->assertActionMounted(TestAction::make(DeleteAction::getDefaultName())->table($thirdNote));
        $this->assertModelExists($thirdNote);

        $this->notesTable($inquiry)
            ->callAction(TestAction::make(DeleteAction::getDefaultName())->table($thirdNote))
            ->assertHasNoActionErrors();

        $this->assertModelMissing($thirdNote);
        $this->assertModelExists($firstNote);
        $this->assertModelExists($secondNote);
    }

    public function test_arbitrary_note_authorship_is_rejected_on_create_and_update(): void
    {
        $otherUser = User::factory()->create(['is_admin' => true]);
        $inquiry = $this->createInquiry();

        try {
            app(InquiryManager::class)->addNote($inquiry, [
                'note' => 'Forged author attempt',
                'user_id' => $otherUser->id,
            ]);
            $this->fail('Note creation must reject user_id in request payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('user_id', $exception->errors());
        }

        $note = app(InquiryManager::class)->addNote($inquiry, ['note' => 'Genuine note']);
        $this->assertTrue($note->user->is($this->admin));

        try {
            app(InquiryManager::class)->updateNote($note, [
                'note' => 'Reassign attempt',
                'user_id' => $otherUser->id,
            ]);
            $this->fail('Note update must reject user_id in request payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('user_id', $exception->errors());
        }

        $this->assertTrue($note->refresh()->user->is($this->admin));

        // Livewire form tamper attempt cannot forge authorship either.
        $this->notesTable($inquiry)
            ->mountAction(TestAction::make(CreateAction::getDefaultName())->table())
            ->set('mountedActions.0.data.user_id', $otherUser->id)
            ->fillForm(['note' => 'UI tamper test'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $uiNote = InquiryNote::where('note', 'UI tamper test')->sole();
        $this->assertTrue($uiNote->user->is($this->admin));
    }

    public function test_confirmed_deletion_removes_children_safely_and_keeps_products_and_admins(): void
    {
        $product = Product::factory()->published()->create();
        $quote = $this->createInquiry(['inquiry_type' => InquiryType::Quote->value, 'customer_name' => 'Delete Target']);
        $line = $quote->inquiryProducts()->create(['product_id' => $product->id, 'requested_quantity' => '5']);
        $note = app(InquiryManager::class)->addNote($quote, ['note' => 'Private staff note']);

        $other = $this->createInquiry(['customer_name' => 'Keep Me']);
        $otherNote = app(InquiryManager::class)->addNote($other, ['note' => 'Other note']);

        $this->assertFalse(Gate::allows('delete', $product));

        $page = $this->viewPage($quote)
            ->mountAction(DeleteAction::class)
            ->assertActionMounted(DeleteAction::class);

        $modalDescription = (string) $page->instance()->getMountedAction()->getModalDescription();
        $this->assertStringContainsString('Delete Target', $modalDescription);
        $this->assertStringContainsString('1 requested product line', $modalDescription);
        $this->assertStringContainsString('1 internal note', $modalDescription);

        $this->assertModelExists($quote);
        $this->assertModelExists($line);
        $this->assertModelExists($note);

        $page->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertRedirect(InquiryResource::getUrl());

        $this->assertModelMissing($quote);
        $this->assertModelMissing($line);
        $this->assertModelMissing($note);
        $this->assertModelExists($other);
        $this->assertModelExists($otherNote);
        $this->assertModelExists($product);
        $this->assertModelExists($this->admin);
        $this->assertTrue(Gate::allows('delete', $product));
    }

    public function test_delete_aborts_if_inquiry_or_notes_change_after_confirmation_opens(): void
    {
        $inquiry = $this->createInquiry(['customer_name' => 'Concurrent Case']);
        $page = $this->viewPage($inquiry)
            ->mountAction(DeleteAction::class)
            ->assertActionMounted(DeleteAction::class);

        // Another admin adds a note while the confirmation dialog is open.
        $newNote = app(InquiryManager::class)->addNote($inquiry, ['note' => 'Important new context']);

        $page->callMountedAction()
            ->assertNotified('This inquiry changed after the confirmation dialog opened. Reload and review it before deleting.');

        $this->assertModelExists($inquiry);
        $this->assertModelExists($newNote);
    }

    public function test_customer_data_and_private_notes_are_escaped_and_never_exposed_publicly(): void
    {
        $xssPayload = '<script>alert("xss")</script>';
        $product = Product::factory()->published()->create();
        $quote = $this->createInquiry([
            'inquiry_type' => InquiryType::Quote->value,
            'customer_name' => $xssPayload,
            'email' => 'safe@example.test',
            'message' => 'Message with '.$xssPayload,
        ]);
        $line = $quote->inquiryProducts()->create([
            'product_id' => $product->id,
            'additional_notes' => 'Product note '.$xssPayload,
        ]);
        $note = app(InquiryManager::class)->addNote($quote, ['note' => 'Secret admin note '.$xssPayload]);

        // Escaped in admin view (never raw script tag).
        $this->get("/admin/inquiries/{$quote->id}")
            ->assertOk()
            ->assertDontSee($xssPayload, false)
            ->assertSeeText($xssPayload);

        // Serialization hides all private data and relationships.
        $this->assertSame(['id' => $quote->id], $quote->load('notes', 'inquiryProducts')->toArray());
        $this->assertSame(['id' => $line->id], $line->toArray());
        $this->assertSame(['id' => $note->id], $note->toArray());
        $this->assertArrayNotHasKey('inquiry_products', $product->load('inquiryProducts')->toArray());
        $this->assertArrayNotHasKey('inquiry_notes', $this->admin->load('inquiryNotes')->toArray());

        // Public homepage exposes no customer info or internal notes.
        auth()->logout();
        $this->get('/')
            ->assertOk()
            ->assertDontSeeText($quote->inquiry_reference)
            ->assertDontSeeText('safe@example.test')
            ->assertDontSeeText('Secret admin note');
    }

    public function test_guests_and_non_admins_cannot_access_or_mutate_inquiries_or_notes(): void
    {
        $inquiry = $this->createInquiry(['customer_name' => 'Private Customer']);
        $note = app(InquiryManager::class)->addNote($inquiry, ['note' => 'Confidential note']);
        $urls = ['/admin/inquiries', "/admin/inquiries/{$inquiry->id}"];

        // Guest checks
        auth()->logout();
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }

        // Non-admin checks
        $regularUser = User::factory()->create(['is_admin' => false])->refresh();
        $this->actingAs($regularUser);

        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }

        foreach ([Inquiry::class, InquiryProduct::class, InquiryNote::class] as $model) {
            $this->assertTrue(Gate::denies('viewAny', $model));
            $this->assertTrue(Gate::denies('create', $model));
        }

        foreach ([$inquiry, $note] as $record) {
            $this->assertTrue(Gate::denies('view', $record));
            $this->assertTrue(Gate::denies('update', $record));
            $this->assertTrue(Gate::denies('delete', $record));
        }

        Livewire::test(ListInquiries::class)->assertForbidden();
        Livewire::test(ViewInquiry::class, ['record' => $inquiry->id])->assertForbidden();
        Livewire::test(NotesRelationManager::class, [
            'ownerRecord' => $inquiry,
            'pageClass' => ViewInquiry::class,
        ])->assertForbidden();

        $manager = app(InquiryManager::class);
        foreach ([
            fn () => $manager->updateStatus($inquiry, InquiryStatus::Closed),
            fn () => $manager->markResponded($inquiry, 'Nope'),
            fn () => $manager->addNote($inquiry, ['note' => 'Unauthorized']),
            fn () => $manager->updateNote($note, ['note' => 'Tampered']),
            fn () => $manager->deleteNote($note),
            fn () => $manager->delete($inquiry),
        ] as $operation) {
            try {
                $operation();
                $this->fail('Unauthorized operation must throw AuthorizationException.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(InquiryStatus::New, $inquiry->refresh()->status);
        $this->assertSame('Confidential note', $note->refresh()->note);
        $this->assertModelExists($inquiry);
        $this->assertModelExists($note);
    }
}
