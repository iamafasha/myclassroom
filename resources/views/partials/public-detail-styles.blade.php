{{-- Styles shared by the public class and course pages. --}}
<style>
            .cp-grid { display: grid; grid-template-columns: minmax(0, 1fr) 22rem; gap: 28px; align-items: start; padding: 32px 0; }
            @media (max-width: 900px) { .cp-grid { grid-template-columns: 1fr; } }
            .cp-crumbs { font-size: 13px; color: rgb(var(--c-gray-500)); margin-bottom: 12px; }
            .cp-crumbs a { text-decoration: none; color: rgb(var(--c-indigo-600)); font-weight: 500; }
            .cp-title { font-size: clamp(28px, 4vw, 40px); font-weight: 800; letter-spacing: -0.02em; margin: 0 0 10px; line-height: 1.15; }
            .cp-lead { font-size: 16px; line-height: 1.6; color: rgb(var(--c-gray-600)); margin: 0 0 16px; white-space: pre-line; }
            .cp-facts { display: flex; flex-wrap: wrap; gap: 8px 18px; font-size: 14px; color: rgb(var(--c-gray-600)); }
            .cp-card { background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-gray-200)); border-radius: 14px; padding: 22px; }
            .cp-section-title { font-size: 18px; font-weight: 700; margin: 28px 0 12px; }
            .cp-module { border: 1px solid rgb(var(--c-gray-200)); border-radius: 12px; background: rgb(var(--c-white)); margin-bottom: 10px; overflow: hidden; }
            .cp-module summary { cursor: pointer; padding: 14px 16px; font-weight: 600; display: flex; justify-content: space-between; gap: 12px; list-style: none; }
            .cp-module summary::-webkit-details-marker { display: none; }
            .cp-module summary span:last-child { color: rgb(var(--c-gray-500)); font-weight: 500; font-size: 13px; white-space: nowrap; }
            .cp-lessons { list-style: none; margin: 0; padding: 0 16px 10px; }
            .cp-lessons li { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 9px 0; border-top: 1px solid rgb(var(--c-gray-100)); font-size: 14px; color: rgb(var(--c-gray-700)); }
            .cp-lock { color: rgb(var(--c-gray-400)); flex-shrink: 0; }
            .cp-offer + .cp-offer { margin-top: 16px; padding-top: 16px; border-top: 1px solid rgb(var(--c-gray-100)); }
            .cp-offer-name { font-weight: 700; font-size: 15px; margin: 0 0 2px; }
            .cp-offer-meta { font-size: 13px; color: rgb(var(--c-gray-500)); margin: 0 0 12px; }
            .cp-price { font-size: 26px; font-weight: 800; margin: 0 0 4px; }
            .cp-actions { display: grid; gap: 8px; }
            .cp-actions form { margin: 0; }
            .cp-actions .pub-btn { width: 100%; }
            .cp-note { font-size: 13px; color: rgb(var(--c-gray-500)); margin: 8px 0 0; }
            .cp-sticky { position: sticky; top: 20px; }
            .cp-course { margin-bottom: 22px; }
            .cp-course-title { display: flex; align-items: center; gap: 10px; font-size: 16px; font-weight: 700; margin: 0 0 10px; }
            .cp-course-title a { text-decoration: none; }
            .cp-course-title a:hover { color: rgb(var(--c-indigo-600)); }
            .cp-step { width: 26px; height: 26px; border-radius: 9999px; background: rgb(var(--c-indigo-50)); color: rgb(var(--c-indigo-700)); font-size: 13px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
            .cp-cover { display: block; width: 100%; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 16px; border: 1px solid rgb(var(--c-gray-200)); margin: 0 0 20px; }
            .cp-course-thumb { width: 56px; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 6px; flex-shrink: 0; border: 1px solid rgb(var(--c-gray-200)); }
</style>
