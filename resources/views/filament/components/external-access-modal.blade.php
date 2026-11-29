<div class="space-y-4">
    <div>
        <h4 class="font-semibold text-gray-900 dark:text-gray-100 mb-2">Dashboard URL</h4>
        <div class="flex items-center space-x-2">
            <input
                type="text"
                class="flex-1 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md text-sm bg-gray-50 dark:bg-gray-700 text-gray-900 dark:text-gray-100"
                value="{{ $dashboardUrl }}"
                readonly
                id="dashboard-url"
            >
            <button
                type="button"
                class="px-3 py-2 bg-blue-500 text-white rounded-md text-sm hover:bg-blue-600"
                onclick="copyToClipboard('dashboard-url', 'Dashboard URL copied!')"
            >
                Copy
            </button>
        </div>
    </div>

    <div>
        <h4 class="font-semibold text-gray-900 dark:text-gray-100 mb-2">Password</h4>
        @if($password)
            <div class="flex items-center space-x-2">
                <input
                    type="text"
                    class="flex-1 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md text-sm bg-gray-50 dark:bg-gray-700 text-gray-900 dark:text-gray-100 font-mono"
                    value="{{ $password }}"
                    readonly
                    id="dashboard-password"
                >
                <button
                    type="button"
                    class="px-3 py-2 bg-green-500 text-white rounded-md text-sm hover:bg-green-600"
                    onclick="copyToClipboard('dashboard-password', 'Password copied!')"
                >
                    Copy
                </button>
            </div>
        @else
            <p class="text-sm text-gray-600 dark:text-gray-400 mb-3">
                Password is hidden and only shown once when generated. Regenerate to create a new one.
            </p>
        @endif
        <button
            type="button"
            wire:click="regenerateExternalAccess"
            wire:confirm="Generate new URL and password? This will invalidate the current credentials."
            wire:loading.attr="disabled"
            class="px-3 py-2 bg-orange-500 text-white rounded-md text-sm hover:bg-orange-600"
        >
            Regenerate Access
        </button>
    </div>

    @if($lastAccessed)
    <div>
        <h4 class="font-semibold text-gray-900 dark:text-gray-100 mb-2">Last Accessed</h4>
        <p class="text-sm text-gray-600 dark:text-gray-400">{{ $lastAccessed }}</p>
    </div>
    @endif

    <div>
        <h4 class="font-semibold text-gray-900 dark:text-gray-100 mb-2">Status</h4>
        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $isActive ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400' : 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400' }}">
            {{ $isActive ? 'Active' : 'Inactive' }}
        </span>
    </div>

    <div class="bg-blue-50 dark:bg-blue-900/20 p-4 rounded-lg">
        <h5 class="font-medium text-blue-900 dark:text-blue-100 mb-2">Instructions</h5>
        <ol class="text-sm text-blue-800 dark:text-blue-200 space-y-1">
            <li>1. Share the Dashboard URL with your external users</li>
            <li>2. Provide them with the password for access</li>
            <li>3. Users will be able to view project progress and tickets</li>
        </ol>
    </div>
</div>

<script>
function copyToClipboard(elementId, message) {
    const element = document.getElementById(elementId);

    if (!element) {
        showNotification('Nothing to copy', 'error');
        return;
    }

    const value = element.value.trim();

    if (!value) {
        showNotification('Nothing to copy', 'error');
        return;
    }

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(value)
            .then(() => showNotification(message, 'success'))
            .catch(() => legacyCopy(element, message));
        return;
    }

    legacyCopy(element, message);
}

function legacyCopy(element, message) {
    element.focus();
    element.select();
    element.setSelectionRange(0, 99999);

    try {
        const copied = document.execCommand('copy');
        showNotification(copied ? message : 'Copy failed - select and copy manually', copied ? 'success' : 'error');
    } catch (e) {
        showNotification('Copy failed - select and copy manually', 'error');
    }

    window.getSelection().removeAllRanges();
}

function showNotification(message, type = 'info') {
    const notification = document.createElement('div');
    notification.className = `fixed top-4 right-4 z-50 px-4 py-2 rounded-md text-white font-medium transition-all duration-300 transform translate-x-full`;

    switch(type) {
        case 'success':
            notification.classList.add('bg-green-500');
            break;
        case 'error':
            notification.classList.add('bg-red-500');
            break;
        default:
            notification.classList.add('bg-blue-500');
    }

    notification.textContent = message;
    document.body.appendChild(notification);

    // Animate in
    setTimeout(() => {
        notification.classList.remove('translate-x-full');
    }, 100);

    // Remove after 3 seconds
    setTimeout(() => {
        notification.classList.add('translate-x-full');
        setTimeout(() => {
            document.body.removeChild(notification);
        }, 300);
    }, 3000);
}
</script>