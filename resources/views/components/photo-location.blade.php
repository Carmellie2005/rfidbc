@props(['latitude', 'longitude'])
@if (is_numeric($latitude) && abs((float) $latitude) <= 90 && is_numeric($longitude) && abs((float) $longitude) <= 180)
    <a href="https://www.google.com/maps/search/?api=1&amp;query={{ $latitude }},{{ $longitude }}"
       target="_blank" rel="noopener noreferrer"
       class="inline-block py-1 text-xs font-semibold text-blue-700 underline dark:text-blue-300">View location on Google Maps <span aria-hidden="true">&#8599;</span></a>
@else
    <span class="text-xs text-slate-500 dark:text-slate-400">Location unavailable</span>
@endif
