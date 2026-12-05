{{--
    Shown in place of a locked lesson: what it costs and a button to pay for it.

    classrooms  the paid classes the reader can unlock this lesson through
    back        same-site path to return to after paying
--}}
@props(['classrooms', 'back' => null])

<div class="content-card" role="region" aria-label="Locked lesson"
     style="margin-top: 20px; display: block; text-align: center; padding: 40px 24px;">
    <div style="width: 52px; height: 52px; margin: 0 auto 14px; border-radius: 9999px; background: rgb(var(--c-indigo-50)); color: rgb(var(--c-indigo-600)); display: flex; align-items: center; justify-content: center;">
        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
        </svg>
    </div>
    <h2 style="margin: 0 0 6px; font-size: 18px; font-weight: 700; color: rgb(var(--c-gray-900));">This lesson is locked</h2>
    <p style="margin: 0 auto 20px; max-width: 28rem; font-size: 14px; color: rgb(var(--c-gray-500));">
        Lessons marked free preview are open to everyone in the class. Pay once to unlock all the other lessons.
    </p>

    @forelse($classrooms as $classroom)
        <form method="POST" action="{{ route('payments.checkout', $classroom) }}" style="margin: 0 0 10px;">
            @csrf
            @if($back)
                <input type="hidden" name="back" value="{{ $back }}">
            @endif
            <button type="submit"
                    style="background-color: #4F46E5; color: white; border: none; padding: 11px 22px; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer;">
                Unlock {{ $classroom->title }} for {{ $classroom->priceLabel() }}
            </button>
        </form>
    @empty
        <p style="margin: 0; font-size: 14px; color: rgb(var(--c-gray-600));">Ask the class admin for access.</p>
    @endforelse
</div>
