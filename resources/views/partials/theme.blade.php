{{--
    Light / dark / system theme.

    Every colour in the views is written as rgb(var(--c-<family>-<shade>)) using the
    Tailwind palette names, so the dark theme is just a second set of values for the
    same names: grays flip end for end, tinted 50-300 shades become dark tints, and
    700-900 shades (used as text on those tints) become light. --s-gray-* is for dark
    grays used as a *background* behind white text: in dark mode they turn into a raised
    gray rather than flipping to near-white. Tailwind utilities read the same variables
    (see tailwind.config.js).

    The choice (light, dark or system) lives in localStorage; the script below resolves it
    before first paint so there is no flash, and follows the OS while it is "system".
--}}
<style>
    :root {
        color-scheme: light;
        --c-white: 255 255 255; --c-shell: 243 241 246;
        --c-gray-50: 249 250 251; --c-gray-100: 243 244 246; --c-gray-200: 229 231 235; --c-gray-300: 209 213 219; --c-gray-400: 156 163 175; --c-gray-500: 107 114 128; --c-gray-600: 75 85 99; --c-gray-700: 55 65 81; --c-gray-800: 31 41 55; --c-gray-900: 17 24 39; --c-gray-950: 3 7 18;
        --c-red-50: 254 242 242; --c-red-100: 254 226 226; --c-red-200: 254 202 202; --c-red-300: 252 165 165; --c-red-400: 248 113 113; --c-red-500: 239 68 68; --c-red-600: 220 38 38; --c-red-700: 185 28 28; --c-red-800: 153 27 27; --c-red-900: 127 29 29; --c-red-950: 69 10 10;
        --c-orange-50: 255 247 237; --c-orange-100: 255 237 213; --c-orange-200: 254 215 170; --c-orange-300: 253 186 116; --c-orange-400: 251 146 60; --c-orange-500: 249 115 22; --c-orange-600: 234 88 12; --c-orange-700: 194 65 12; --c-orange-800: 154 52 18; --c-orange-900: 124 45 18; --c-orange-950: 67 20 7;
        --c-amber-50: 255 251 235; --c-amber-100: 254 243 199; --c-amber-200: 253 230 138; --c-amber-300: 252 211 77; --c-amber-400: 251 191 36; --c-amber-500: 245 158 11; --c-amber-600: 217 119 6; --c-amber-700: 180 83 9; --c-amber-800: 146 64 14; --c-amber-900: 120 53 15; --c-amber-950: 69 26 3;
        --c-yellow-50: 254 252 232; --c-yellow-100: 254 249 195; --c-yellow-200: 254 240 138; --c-yellow-300: 253 224 71; --c-yellow-400: 250 204 21; --c-yellow-500: 234 179 8; --c-yellow-600: 202 138 4; --c-yellow-700: 161 98 7; --c-yellow-800: 133 77 14; --c-yellow-900: 113 63 18; --c-yellow-950: 66 32 6;
        --c-green-50: 240 253 244; --c-green-100: 220 252 231; --c-green-200: 187 247 208; --c-green-300: 134 239 172; --c-green-400: 74 222 128; --c-green-500: 34 197 94; --c-green-600: 22 163 74; --c-green-700: 21 128 61; --c-green-800: 22 101 52; --c-green-900: 20 83 45; --c-green-950: 5 46 22;
        --c-emerald-50: 236 253 245; --c-emerald-100: 209 250 229; --c-emerald-200: 167 243 208; --c-emerald-300: 110 231 183; --c-emerald-400: 52 211 153; --c-emerald-500: 16 185 129; --c-emerald-600: 5 150 105; --c-emerald-700: 4 120 87; --c-emerald-800: 6 95 70; --c-emerald-900: 6 78 59; --c-emerald-950: 2 44 34;
        --c-teal-50: 240 253 250; --c-teal-100: 204 251 241; --c-teal-200: 153 246 228; --c-teal-300: 94 234 212; --c-teal-400: 45 212 191; --c-teal-500: 20 184 166; --c-teal-600: 13 148 136; --c-teal-700: 15 118 110; --c-teal-800: 17 94 89; --c-teal-900: 19 78 74; --c-teal-950: 4 47 46;
        --c-sky-50: 240 249 255; --c-sky-100: 224 242 254; --c-sky-200: 186 230 253; --c-sky-300: 125 211 252; --c-sky-400: 56 189 248; --c-sky-500: 14 165 233; --c-sky-600: 2 132 199; --c-sky-700: 3 105 161; --c-sky-800: 7 89 133; --c-sky-900: 12 74 110; --c-sky-950: 8 47 73;
        --c-blue-50: 239 246 255; --c-blue-100: 219 234 254; --c-blue-200: 191 219 254; --c-blue-300: 147 197 253; --c-blue-400: 96 165 250; --c-blue-500: 59 130 246; --c-blue-600: 37 99 235; --c-blue-700: 29 78 216; --c-blue-800: 30 64 175; --c-blue-900: 30 58 138; --c-blue-950: 23 37 84;
        --c-indigo-50: 238 242 255; --c-indigo-100: 224 231 255; --c-indigo-200: 199 210 254; --c-indigo-300: 165 180 252; --c-indigo-400: 129 140 248; --c-indigo-500: 99 102 241; --c-indigo-600: 79 70 229; --c-indigo-700: 67 56 202; --c-indigo-800: 55 48 163; --c-indigo-900: 49 46 129; --c-indigo-950: 30 27 75;
        --c-violet-50: 245 243 255; --c-violet-100: 237 233 254; --c-violet-200: 221 214 254; --c-violet-300: 196 181 253; --c-violet-400: 167 139 250; --c-violet-500: 139 92 246; --c-violet-600: 124 58 237; --c-violet-700: 109 40 217; --c-violet-800: 91 33 182; --c-violet-900: 76 29 149; --c-violet-950: 46 16 101;
        --c-purple-50: 250 245 255; --c-purple-100: 243 232 255; --c-purple-200: 233 213 255; --c-purple-300: 216 180 254; --c-purple-400: 192 132 252; --c-purple-500: 168 85 247; --c-purple-600: 147 51 234; --c-purple-700: 126 34 206; --c-purple-800: 107 33 168; --c-purple-900: 88 28 135; --c-purple-950: 59 7 100;
        --c-pink-50: 253 242 248; --c-pink-100: 252 231 243; --c-pink-200: 251 207 232; --c-pink-300: 249 168 212; --c-pink-400: 244 114 182; --c-pink-500: 236 72 153; --c-pink-600: 219 39 119; --c-pink-700: 190 24 93; --c-pink-800: 157 23 77; --c-pink-900: 131 24 67; --c-pink-950: 80 7 36;
        --s-gray-600: 75 85 99; --s-gray-700: 55 65 81; --s-gray-800: 31 41 55; --s-gray-900: 17 24 39;
    }

    /* Paper is always light: printing never uses the dark values. */
    @media screen {
        :root[data-theme="dark"] {
            color-scheme: dark;
            --c-white: 21 26 34; --c-shell: 11 14 20;
            --c-gray-50: 26 32 42; --c-gray-100: 34 41 53; --c-gray-200: 44 52 66; --c-gray-300: 58 67 82; --c-gray-400: 112 121 137; --c-gray-500: 150 159 174; --c-gray-600: 178 186 199; --c-gray-700: 203 210 220; --c-gray-800: 226 231 238; --c-gray-900: 241 244 248; --c-gray-950: 248 250 252;
            --c-red-50: 47 31 38; --c-red-100: 60 34 40; --c-red-200: 78 37 43; --c-red-300: 104 42 47; --c-red-400: 248 113 113; --c-red-500: 239 68 68; --c-red-600: 248 113 113; --c-red-700: 252 165 165; --c-red-800: 254 202 202; --c-red-900: 254 226 226; --c-red-950: 254 242 242;
            --c-orange-50: 48 37 33; --c-orange-100: 62 42 32; --c-orange-200: 80 49 31; --c-orange-300: 108 60 29; --c-orange-400: 251 146 60; --c-orange-500: 249 115 22; --c-orange-600: 251 146 60; --c-orange-700: 253 186 116; --c-orange-800: 254 215 170; --c-orange-900: 255 237 213; --c-orange-950: 255 247 237;
            --c-amber-50: 48 42 31; --c-amber-100: 61 50 30; --c-amber-200: 79 60 28; --c-amber-300: 106 76 25; --c-amber-400: 251 191 36; --c-amber-500: 245 158 11; --c-amber-600: 251 191 36; --c-amber-700: 252 211 77; --c-amber-800: 253 230 138; --c-amber-900: 254 243 199; --c-amber-950: 255 251 235;
            --c-yellow-50: 47 44 31; --c-yellow-100: 59 54 29; --c-yellow-200: 76 66 27; --c-yellow-300: 102 84 24; --c-yellow-400: 250 204 21; --c-yellow-500: 234 179 8; --c-yellow-600: 250 204 21; --c-yellow-700: 253 224 71; --c-yellow-800: 254 240 138; --c-yellow-900: 254 249 195; --c-yellow-950: 254 252 232;
            --c-green-50: 23 47 41; --c-green-100: 23 57 45; --c-green-200: 24 70 50; --c-green-300: 26 91 57; --c-green-400: 74 222 128; --c-green-500: 34 197 94; --c-green-600: 74 222 128; --c-green-700: 134 239 172; --c-green-800: 187 247 208; --c-green-900: 220 252 231; --c-green-950: 240 253 244;
            --c-emerald-50: 20 45 45; --c-emerald-100: 20 55 51; --c-emerald-200: 20 67 59; --c-emerald-300: 19 86 70; --c-emerald-400: 52 211 153; --c-emerald-500: 16 185 129; --c-emerald-600: 52 211 153; --c-emerald-700: 110 231 183; --c-emerald-800: 167 243 208; --c-emerald-900: 209 250 229; --c-emerald-950: 236 253 245;
            --c-teal-50: 21 45 50; --c-teal-100: 21 54 58; --c-teal-200: 21 67 68; --c-teal-300: 21 86 84; --c-teal-400: 45 212 191; --c-teal-500: 20 184 166; --c-teal-600: 45 212 191; --c-teal-700: 94 234 212; --c-teal-800: 153 246 228; --c-teal-900: 204 251 241; --c-teal-950: 240 253 250;
            --c-sky-50: 20 43 58; --c-sky-100: 20 51 70; --c-sky-200: 19 62 86; --c-sky-300: 18 79 110; --c-sky-400: 56 189 248; --c-sky-500: 14 165 233; --c-sky-600: 56 189 248; --c-sky-700: 125 211 252; --c-sky-800: 186 230 253; --c-sky-900: 224 242 254; --c-sky-950: 240 249 255;
            --c-blue-50: 26 38 59; --c-blue-100: 28 45 72; --c-blue-200: 31 53 89; --c-blue-300: 35 66 115; --c-blue-400: 96 165 250; --c-blue-500: 59 130 246; --c-blue-600: 96 165 250; --c-blue-700: 147 197 253; --c-blue-800: 191 219 254; --c-blue-900: 219 234 254; --c-blue-950: 239 246 255;
            --c-indigo-50: 30 35 59; --c-indigo-100: 35 40 71; --c-indigo-200: 41 46 88; --c-indigo-300: 51 55 113; --c-indigo-400: 129 140 248; --c-indigo-500: 99 102 241; --c-indigo-600: 129 140 248; --c-indigo-700: 165 180 252; --c-indigo-800: 199 210 254; --c-indigo-900: 224 231 255; --c-indigo-950: 238 242 255;
            --c-violet-50: 35 34 59; --c-violet-100: 42 38 72; --c-violet-200: 52 43 89; --c-violet-300: 66 51 115; --c-violet-400: 167 139 250; --c-violet-500: 139 92 246; --c-violet-600: 167 139 250; --c-violet-700: 196 181 253; --c-violet-800: 221 214 254; --c-violet-900: 237 233 254; --c-violet-950: 245 243 255;
            --c-purple-50: 39 33 60; --c-purple-100: 47 37 72; --c-purple-200: 59 41 89; --c-purple-300: 77 48 115; --c-purple-400: 192 132 252; --c-purple-500: 168 85 247; --c-purple-600: 192 132 252; --c-purple-700: 216 180 254; --c-purple-800: 233 213 255; --c-purple-900: 243 232 255; --c-purple-950: 250 245 255;
            --c-pink-50: 47 32 48; --c-pink-100: 60 34 55; --c-pink-200: 77 38 65; --c-pink-300: 103 43 79; --c-pink-400: 244 114 182; --c-pink-500: 236 72 153; --c-pink-600: 244 114 182; --c-pink-700: 249 168 212; --c-pink-800: 251 207 232; --c-pink-900: 252 231 243; --c-pink-950: 253 242 248;
            --s-gray-600: 90 103 127; --s-gray-700: 78 90 112; --s-gray-800: 69 80 100; --s-gray-900: 59 69 87;
        }
    }
</style>
<script>
    (function () {
        var media = window.matchMedia('(prefers-color-scheme: dark)');

        function preference() {
            try {
                var stored = localStorage.getItem('theme');
                return stored === 'light' || stored === 'dark' ? stored : 'system';
            } catch (e) {
                return 'system';
            }
        }

        function apply() {
            var pref = preference();
            var dark = pref === 'dark' || (pref === 'system' && media.matches);
            document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
            document.documentElement.setAttribute('data-theme-preference', pref);
        }

        window.setThemePreference = function (pref) {
            try {
                if (pref === 'light' || pref === 'dark') localStorage.setItem('theme', pref);
                else localStorage.removeItem('theme');
            } catch (e) {}
            apply();
            window.dispatchEvent(new CustomEvent('theme-changed', { detail: preference() }));
        };
        window.getThemePreference = preference;

        apply();
        media.addEventListener('change', apply);
        // Another tab changed it.
        window.addEventListener('storage', function (e) { if (e.key === 'theme') apply(); });
        // wire:navigate swaps the page; make sure the attributes survive it.
        document.addEventListener('livewire:navigated', apply);
    })();
</script>
