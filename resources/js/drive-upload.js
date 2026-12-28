/**
 * Sends one file to a Google Drive upload session and resolves with the Drive file id.
 * The session URL comes from a Livewire prepare* method. onProgress gets a percentage.
 */
window.KudosDriveUpload = function (file, sessionUrl, onProgress = () => {}) {
    return new Promise((resolve, reject) => {
        const request = new XMLHttpRequest();
        request.open('PUT', sessionUrl);
        request.setRequestHeader('Content-Type', file.type || 'application/octet-stream');
        request.upload.onprogress = (event) => onProgress(event.lengthComputable ? Math.round(event.loaded / event.total * 100) : 0);
        request.onload = () => {
            try {
                const id = JSON.parse(request.responseText).id;
                request.status < 300 && id ? resolve(id) : reject(new Error('upload'));
            } catch (error) {
                reject(error);
            }
        };
        request.onerror = () => reject(new Error('upload'));
        request.send(file);
    });
};

/**
 * Files on the clipboard, with a readable name for screenshots (browsers call them all image.png).
 */
window.KudosClipboardFiles = function (event, prefix) {
    const clipboard = event.clipboardData || window.clipboardData;
    if (! clipboard) { return []; }

    const fromItems = Array.from(clipboard.items || []).filter((item) => item.kind === 'file').map((item) => item.getAsFile()).filter(Boolean);
    const files = fromItems.length > 0 ? fromItems : Array.from(clipboard.files || []);
    const timestamp = new Date().toISOString().replace(/[:.]/g, '-').slice(0, 19);

    return files.map((file, index) => {
        if (file.name && ! /^image\.(png|jpe?g|webp|gif)$/i.test(file.name)) { return file; }
        const extension = ((file.type || '').split('/')[1] || 'bin').replace('jpeg', 'jpg');

        return new File([file], `${prefix}_${timestamp}_${index + 1}.${extension}`, { type: file.type || 'application/octet-stream' });
    });
};
