{!! '<' . '?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url>
        <loc>{{ route('home') }}</loc>
        <changefreq>daily</changefreq>
    </url>
    <url><loc>{{ route('privacy') }}</loc></url>
    <url><loc>{{ route('cookies') }}</loc></url>
@foreach($classrooms as $classroom)
    <url>
        <loc>{{ $classroom->url() }}</loc>
        <lastmod>{{ $classroom->updated_at?->toAtomString() }}</lastmod>
    </url>
@endforeach
@foreach($courses as $course)
    <url>
        <loc>{{ $course->url() }}</loc>
        <lastmod>{{ $course->updated_at?->toAtomString() }}</lastmod>
    </url>
@endforeach
</urlset>
