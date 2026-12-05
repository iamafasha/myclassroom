<?php

use App\Models\{Classroom, User};
use Livewire\Livewire;

function seedEditableClassroom(): array
{
    $admin = User::factory()->create();
    $stranger = User::factory()->create();

    $classroom = Classroom::create(['title' => 'Original Name', 'admin_id' => $admin->id]);

    return compact('admin', 'stranger', 'classroom');
}

it('renames a class from the list', function () {
    ['admin' => $admin, 'classroom' => $classroom] = seedEditableClassroom();

    Livewire::actingAs($admin)->test('classes.index')
        ->call('startEditing', $classroom->id)
        ->assertSet('editingId', $classroom->id)
        ->assertSet('editingTitle', 'Original Name')
        ->set('editingTitle', '  Renamed Class  ')
        ->call('updateClassroom')
        ->assertHasNoErrors()
        ->assertSet('editingId', null)
        ->assertSee('Renamed Class');

    expect($classroom->refresh()->title)->toBe('Renamed Class');
});

it('renames a class from its management page', function () {
    ['admin' => $admin, 'classroom' => $classroom] = seedEditableClassroom();

    Livewire::actingAs($admin)->test('classes.show', ['classroom' => $classroom])
        ->call('startEditingClass')
        ->assertSet('tab', 'settings')
        ->set('title', 'New Title')
        ->call('updateClass')
        ->assertHasNoErrors()
        ->assertSet('tab', 'settings')
        ->assertSee('Class saved.');

    expect($classroom->refresh()->title)->toBe('New Title');
});

it('changes the name and type of a class from the list', function () {
    ['admin' => $admin, 'classroom' => $classroom] = seedEditableClassroom();

    Livewire::actingAs($admin)->test('classes.index')
        ->call('startEditing', $classroom->id)
        ->assertSet('editingIsPublic', false)
        ->assertSee('Class type')
        ->set('editingTitle', 'Open Class')
        ->set('editingIsPublic', true)
        ->call('updateClassroom')
        ->assertHasNoErrors()
        ->assertSet('editingId', null);

    $classroom->refresh();
    expect($classroom->title)->toBe('Open Class')
        ->and($classroom->is_public)->toBeTrue();
});

it('changes the type of a class from its management page', function () {
    ['admin' => $admin, 'classroom' => $classroom] = seedEditableClassroom();
    $classroom->update(['is_public' => true]);

    Livewire::actingAs($admin)->test('classes.show', ['classroom' => $classroom])
        ->call('startEditingClass')
        ->assertSet('isPublic', true)
        ->set('isPublic', false)
        ->call('updateClass')
        ->assertHasNoErrors();

    expect($classroom->refresh()->is_public)->toBeFalse();
});

it('discards unsaved changes on the settings tab', function () {
    ['admin' => $admin, 'classroom' => $classroom] = seedEditableClassroom();

    Livewire::actingAs($admin)->test('classes.show', ['classroom' => $classroom])
        ->call('startEditingClass')
        ->set('title', 'Never Saved')
        ->set('isPublic', true)
        ->call('cancelEditingClass')
        ->assertSet('title', 'Original Name')
        ->assertSet('isPublic', false);

    $classroom->refresh();
    expect($classroom->title)->toBe('Original Name')
        ->and($classroom->is_public)->toBeFalse();
});

it('rejects a blank class title', function () {
    ['admin' => $admin, 'classroom' => $classroom] = seedEditableClassroom();

    Livewire::actingAs($admin)->test('classes.index')
        ->call('startEditing', $classroom->id)
        ->set('editingTitle', '')
        ->call('updateClassroom')
        ->assertHasErrors(['editingTitle']);

    expect($classroom->refresh()->title)->toBe('Original Name');
});

it('stops a non-admin from renaming a class from the list', function () {
    ['stranger' => $stranger, 'classroom' => $classroom] = seedEditableClassroom();

    Livewire::actingAs($stranger)->test('classes.index')
        ->call('startEditing', $classroom->id)
        ->assertForbidden();
});

it('stops a non-admin from opening the management page to rename', function () {
    ['stranger' => $stranger, 'classroom' => $classroom] = seedEditableClassroom();

    Livewire::actingAs($stranger)->test('classes.show', ['classroom' => $classroom])
        ->assertForbidden();
});

it('edits the class on a Settings tab that opens from the address', function () {
    ['admin' => $admin, 'classroom' => $classroom] = seedEditableClassroom();

    $this->actingAs($admin)->get(route('classes.show', $classroom) . '?tab=settings')
        ->assertOk()
        ->assertSee('Class details')
        ->assertSee('Delete this class')
        ->assertDontSee('>Edit class</h2>', false);

    $this->actingAs($admin)->get(route('classes.show', $classroom))
        ->assertOk()
        ->assertDontSee('Class details')
        ->assertSee('Class Attendees');

    Livewire::withQueryParams(['tab' => 'settings'])->actingAs($admin)
        ->test('classes.show', ['classroom' => $classroom])
        ->assertSet('tab', 'settings')
        ->assertSet('title', 'Original Name');
});
