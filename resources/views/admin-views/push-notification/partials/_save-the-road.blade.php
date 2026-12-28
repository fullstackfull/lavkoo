<x-k.save>
    <button type="reset" class="btn btn-secondary px-4 {{ getDemoModeFormButton(type: 'class') }}">
        {{ translate('reset') }}
    </button>
    <button type="{{ getDemoModeFormButton(type: 'button') }}"
            class="btn btn-primary px-4 {{ getDemoModeFormButton(type: 'class') }}">{{ translate('save') }}
    </button>
</x-k.save>
