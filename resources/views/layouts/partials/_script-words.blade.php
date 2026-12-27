<script>
    window.scriptWords = @json(\App\Services\Localization\ScriptWords::all());
    window.inTheirWords = function (sentence) {
        return window.scriptWords[sentence] || sentence;
    };
</script>
