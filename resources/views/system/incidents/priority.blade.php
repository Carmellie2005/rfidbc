@php
    $options = \App\Support\IncidentPriority::options();
    $previous = $existingPriority ?? null;
    $rules = [];
    foreach ($incidentCategories as $categoryName) {
        $rules[$categoryName] = \App\Support\IncidentPriority::classify($categoryName, null, $previous)->value;
    }
    $initialCategory = is_string($initialCategory) ? $initialCategory : '';
    $minimum = $rules[$initialCategory] ?? 'normal';
    $requested = old($field);
    $selected = \App\Support\IncidentPriority::classify(
        $initialCategory,
        is_string($requested) ? $requested : null,
        $previous
    )->value;
@endphp
<div x-data="{ rules: @js($rules), levels: @js(array_keys($options)), minimum: @js($minimum), chosen: @js($selected) }"
     x-on:incident-category.window="minimum = rules[$event.detail] || 'normal'; chosen = minimum">
    <label for="{{ $field }}" class="block text-sm font-medium text-slate-700">Priority</label>
    <select id="{{ $field }}" name="{{ $field }}" x-model="chosen"
            @if ($field === 'incident_priority') form="patrol-record-form" @endif
            class="mt-1 block h-11 w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
        @foreach ($options as $value => $label)
            <option value="{{ $value }}" @selected($selected === $value)
                    :disabled="levels.indexOf('{{ $value }}') < levels.indexOf(minimum)">{{ $label }}</option>
        @endforeach
    </select>
    <p class="mt-1 text-xs leading-5 text-slate-600" aria-live="polite">
        <span x-show="chosen === 'low'">The supervisor will see this in the app.</span>
        <span x-show="chosen === 'normal'">The supervisor gets an in-app alert and a push notification.</span>
        <span x-cloak x-show="chosen === 'high'" class="font-semibold text-red-700">Critical reports trigger a dashboard alarm, push notification and email.</span>
        <span x-show="minimum !== 'high'">You can raise the priority if needed.</span>
    </p>
    <x-input-error :messages="$errors->get($field)" class="mt-2" />
</div>
