<?php

use App\Models\{Classroom, Course, Module, ModuleContent, Payment, User};
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    config([
        'payments.default' => 'flutterwave',
        'payments.gateways.flutterwave.secret_key' => 'FLWSECK_TEST-x',
        'payments.gateways.flutterwave.webhook_hash' => 'hook-secret',
        'payments.gateways.flutterwave.base_url' => 'https://flw.test/v3',
    ]);
});

/** A public class at KES 2,500 with one course: a free preview lesson and a paid one. */
function seedPaidClass(): array
{
    $admin = User::factory()->create();
    $student = User::factory()->create();

    $classroom = Classroom::create(['title' => 'Paid Physics', 'is_public' => true, 'admin_id' => $admin->id]);
    $classroom->setPrice(2500, 'KES');

    $course = Course::create(['title' => 'Physics 101', 'slug' => 'physics-101', 'created_by' => $admin->id]);
    $classroom->addCourse($course->id);

    $module = Module::create(['course_id' => $course->id, 'title' => 'Week 1', 'slug' => 'week-1', 'sort_order' => 1]);
    $preview = ModuleContent::create(['module_id' => $module->id, 'label' => 'Intro', 'sort_order' => 1, 'is_free_preview' => true]);
    $paid = ModuleContent::create(['module_id' => $module->id, 'label' => 'Deep dive', 'sort_order' => 2]);

    return compact('admin', 'student', 'classroom', 'course', 'preview', 'paid');
}

function fakeFlutterwaveVerify(Payment $payment, string $status = 'successful', $amount = 2500, string $currency = 'KES'): void
{
    Http::fake([
        'flw.test/v3/transactions/verify_by_reference*' => Http::response([
            'status' => 'success',
            'data' => ['id' => 987, 'tx_ref' => $payment->reference, 'status' => $status, 'amount' => $amount, 'currency' => $currency],
        ]),
    ]);
}

it('opens only free preview lessons to someone who joined a paid class', function () {
    ['student' => $student, 'classroom' => $classroom, 'preview' => $preview, 'paid' => $paid] = seedPaidClass();

    $classroom->join($student);

    expect($preview->isLockedFor($student))->toBeFalse()
        ->and($paid->isLockedFor($student))->toBeTrue();

    $this->actingAs($student)->get(route('content.show', $paid->id))
        ->assertOk()
        ->assertSee('This lesson is locked')
        ->assertSee('Unlock Paid Physics for KES 2,500');

    $this->actingAs($student)->get(route('content.show', $preview->id))
        ->assertOk()
        ->assertDontSee('This lesson is locked');

    $this->actingAs($student)->post(route('content.toggle-complete', $paid->id))->assertForbidden();
});

it('never locks the course owner, invited people, or members from before the price', function () {
    ['admin' => $admin, 'classroom' => $classroom, 'paid' => $paid] = seedPaidClass();

    $invited = User::factory()->create();
    $classroom->inviteByEmail($invited->email, $admin);

    expect($paid->isLockedFor($admin))->toBeFalse()
        ->and($paid->isLockedFor($invited))->toBeFalse();

    $free = Classroom::create(['title' => 'Was free', 'is_public' => true, 'admin_id' => $admin->id]);
    $early = User::factory()->create();
    $free->join($early);
    $free->setPrice(10, 'USD');

    expect($free->hasUnlocked($early))->toBeTrue()
        ->and($free->hasUnlocked(User::factory()->create()))->toBeFalse();
});

it('sends the payer to the Flutterwave checkout page', function () {
    ['student' => $student, 'classroom' => $classroom] = seedPaidClass();
    $classroom->join($student);

    Http::fake([
        'flw.test/v3/payments' => Http::response(['status' => 'success', 'data' => ['link' => 'https://checkout.flutterwave.test/pay/abc']]),
    ]);

    $this->actingAs($student)
        ->post(route('payments.checkout', $classroom), ['back' => '/classes'])
        ->assertRedirect('https://checkout.flutterwave.test/pay/abc');

    $payment = Payment::sole();
    expect($payment->status)->toBe(Payment::PENDING)
        ->and($payment->gateway)->toBe('flutterwave')
        ->and((float) $payment->amount)->toBe(2500.0)
        ->and($payment->currency)->toBe('KES');

    Http::assertSent(fn ($request) => $request->url() === 'https://flw.test/v3/payments'
        && $request['tx_ref'] === $payment->reference
        && $request['currency'] === 'KES'
        && $request->hasHeader('Authorization', 'Bearer FLWSECK_TEST-x'));
});

it('unlocks the class when the return trip is confirmed by Flutterwave', function () {
    ['student' => $student, 'classroom' => $classroom, 'paid' => $paid] = seedPaidClass();
    $classroom->join($student);
    $payment = Payment::startFor($classroom, $student);

    fakeFlutterwaveVerify($payment);

    $this->actingAs($student)
        ->get(route('payments.return', $payment->reference) . '?status=successful')
        ->assertRedirect()
        ->assertSessionHas('payment_status');

    expect($payment->fresh()->isSuccessful())->toBeTrue()
        ->and($payment->fresh()->gateway_transaction_id)->toBe('987')
        ->and($paid->isLockedFor($student))->toBeFalse();
});

it('ignores what the redirect claims when Flutterwave says it failed', function () {
    ['student' => $student, 'classroom' => $classroom, 'paid' => $paid] = seedPaidClass();
    $classroom->join($student);
    $payment = Payment::startFor($classroom, $student);

    fakeFlutterwaveVerify($payment, status: 'failed');

    $this->actingAs($student)
        ->get(route('payments.return', $payment->reference) . '?status=successful')
        ->assertSessionHas('payment_error');

    expect($payment->fresh()->isFailed())->toBeTrue()
        ->and($paid->isLockedFor($student))->toBeTrue();
});

it('does not unlock for an underpayment or the wrong currency', function (int $amount, string $currency) {
    ['student' => $student, 'classroom' => $classroom] = seedPaidClass();
    $classroom->join($student);
    $payment = Payment::startFor($classroom, $student);

    fakeFlutterwaveVerify($payment, amount: $amount, currency: $currency);
    $payment->confirm();

    expect($payment->fresh()->isFailed())->toBeTrue()
        ->and($classroom->hasUnlocked($student))->toBeFalse();
})->with([
    'too little' => [100, 'KES'],
    'other currency' => [2500, 'USD'],
]);

it('unlocks from a genuine webhook and rejects one without the hash', function () {
    ['student' => $student, 'classroom' => $classroom] = seedPaidClass();
    $classroom->join($student);
    $payment = Payment::startFor($classroom, $student);

    fakeFlutterwaveVerify($payment);

    $body = ['event' => 'charge.completed', 'data' => ['id' => 987, 'tx_ref' => $payment->reference, 'status' => 'successful']];

    $this->postJson(route('payments.webhook', 'flutterwave'), $body, ['verif-hash' => 'wrong'])->assertStatus(401);
    expect($classroom->hasUnlocked($student))->toBeFalse();

    $this->postJson(route('payments.webhook', 'flutterwave'), $body, ['verif-hash' => 'hook-secret'])->assertOk();
    expect($classroom->hasUnlocked($student))->toBeTrue();

    // Retried deliveries settle nothing twice.
    $this->postJson(route('payments.webhook', 'flutterwave'), $body, ['verif-hash' => 'hook-secret'])->assertOk();
    expect(Payment::where('status', Payment::SUCCESSFUL)->count())->toBe(1);
});

it('keeps access for someone who paid, left and came back', function () {
    ['student' => $student, 'classroom' => $classroom] = seedPaidClass();
    $classroom->join($student);
    $payment = Payment::startFor($classroom, $student);
    fakeFlutterwaveVerify($payment);
    $payment->confirm();

    $classroom->users()->detach($student->id);
    $classroom->join($student);

    expect($classroom->hasUnlocked($student))->toBeTrue();
});

it('lets only the course owner mark a lesson as a free preview', function () {
    ['admin' => $admin, 'student' => $student, 'classroom' => $classroom, 'paid' => $paid] = seedPaidClass();
    $classroom->join($student);

    Livewire::actingAs($admin)->test('content-show', ['moduleContent' => $paid->id])
        ->call('toggleFreePreview');

    expect($paid->fresh()->is_free_preview)->toBeTrue()
        ->and($paid->fresh()->isLockedFor($student))->toBeFalse();

    Livewire::actingAs($student)->test('content-show', ['moduleContent' => $paid->id])
        ->call('toggleFreePreview')
        ->assertForbidden();
});

it('sets a price from the Edit class dialog', function () {
    $admin = User::factory()->create();
    $classroom = Classroom::create(['title' => 'Maths', 'is_public' => true, 'admin_id' => $admin->id]);

    Livewire::actingAs($admin)->test('classes.show', ['classroom' => $classroom])
        ->call('startEditingClass')
        ->set('price', '19.99')
        ->set('currency', 'USD')
        ->call('updateClass')
        ->assertHasNoErrors();

    expect($classroom->fresh()->priceLabel())->toBe('USD 19.99');

    Livewire::actingAs($admin)->test('classes.show', ['classroom' => $classroom->fresh()])
        ->call('startEditingClass')
        ->set('price', '')
        ->call('updateClass');

    expect($classroom->fresh()->isPaid())->toBeFalse();
});

it('shows the price, the preview badge and the padlock to someone on the free preview', function () {
    ['student' => $student, 'classroom' => $classroom, 'course' => $course] = seedPaidClass();

    Livewire::actingAs($student)->test('classes.index')
        ->set('tab', 'discover')
        ->assertSee('KES 2,500')
        ->assertSee('Join free preview');

    $classroom->join($student);

    Livewire::actingAs($student)->test('classes.index')
        ->set('tab', 'attending')
        ->assertSee("You're on the free preview.", false)
        ->assertSee('Unlock for KES 2,500');

    $this->actingAs($student)->get($course->modules()->first()->url())
        ->assertOk()
        ->assertSee('Free preview')
        ->assertSee('Locked');
});
