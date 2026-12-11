<div class="card-ex p-4 mb-4">
    <h6 class="fw-bold mb-3">Images</h6>

    <?php if (!empty($media)): ?>
        <div class="form-text mb-2">Current images</div>
        <div class="row mb-3" id="existingMedia">
            <?php foreach ($media as $m): ?>
                <div class="col-md-2 col-4 mb-2" data-existing-id="<?= (int)$m['id'] ?>">
                    <div class="position-relative">
                        <img src="<?= url($m['file_path']) ?>" class="img-fluid rounded border">
                        <button type="button"
                            class="btn btn-sm btn-danger existing-remove-btn"
                            data-media-id="<?= (int)$m['id'] ?>"
                            aria-label="Remove image"
                            title="Remove image">&times;</button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <!-- Media the user removes gets tracked here and deleted server-side on submit -->
        <input type="hidden" name="removed_media_ids" id="removedMediaIds" value="">
    <?php endif; ?>

    <label class="form-label fw-semibold">Upload Images</label>

    <div id="dropZone" class="photo-dropzone" tabindex="0">
        <input
            type="file"
            id="photoInput"
            name="photos[]"
            accept="image/jpeg,image/png,image/webp"
            multiple
            <?= empty($media) ? 'required' : '' ?>
            hidden>
        <div class="photo-dropzone-icon">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#9aa0a6" stroke-width="1.5">
                <path d="M14 3v4a1 1 0 0 0 1 1h4" />
                <path d="M17 21H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7l5 5v11a2 2 0 0 1-2 2Z" />
                <path d="M12 11v6M9 14h6" />
            </svg>
        </div>
        <div class="photo-dropzone-title">Select Images to Upload</div>
        <div class="photo-dropzone-sub">or Drag and Drop, Copy and Paste Images</div>
    </div>

    <div class="form-text mt-2">
        Accepted formats: <strong>.jpg, .jpeg, .png, .webp</strong> — up to 10MB each.
        Your <strong><?= htmlspecialchars(ucfirst($subName)) ?></strong> plan allows up to
        <strong><?= (int)$activeListings ?></strong> photo<?= $activeListings != 1 ? 's' : '' ?>.
    </div>

    <span id="photoError" class="text-danger small d-block mt-2" style="display:none;"></span>

    <div class="row mt-3" id="photoPreview"></div>

    <?php if ($hasDraft): ?>
        <div class="form-text text-warning">Photos can't be restored from a draft — please re-select them.</div>
    <?php endif; ?>
</div>

<style>
    .photo-dropzone {
        border: 1.5px dashed #cfd3d8;
        border-radius: 10px;
        background: #fafbfc;
        padding: 40px 20px;
        text-align: center;
        cursor: pointer;
        transition: border-color .15s ease, background-color .15s ease;
    }

    .photo-dropzone:hover,
    .photo-dropzone:focus,
    .photo-dropzone.is-dragover {
        border-color: #8a8f98;
        background: #f3f4f6;
        outline: none;
    }

    .photo-dropzone.is-invalid {
        border-color: #dc3545;
        background: #fdf3f4;
    }

    .photo-dropzone-icon {
        margin-bottom: 12px;
    }

    .photo-dropzone-title {
        font-weight: 600;
        color: #333;
        font-size: 0.95rem;
    }

    .photo-dropzone-sub {
        color: #8a8f98;
        font-size: 0.8rem;
        margin-top: 4px;
    }

    #photoPreview img,
    #existingMedia img {
        aspect-ratio: 1 / 1;
        object-fit: cover;
        width: 100%;
    }

    .existing-remove-btn,
    .preview-remove-btn {
        position: absolute;
        top: 4px;
        right: 4px;
        width: 22px;
        height: 22px;
        padding: 0;
        line-height: 1;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 14px;
    }
</style>

<script>
    (function() {
        const maxPhotos = <?= (int)$activeListings ?>;
        const maxSizeMB = 10;
        const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
        const existingCount = <?= !empty($media) ? count($media) : 0 ?>;

        const dropZone = document.getElementById('dropZone');
        const input = document.getElementById('photoInput');
        const preview = document.getElementById('photoPreview');
        const errorEl = document.getElementById('photoError');
        const form = input.closest('form');
        const submitBtn = form ? form.querySelector('[type="submit"]') : null;
        const existingMediaWrap = document.getElementById('existingMedia');
        const removedIdsInput = document.getElementById('removedMediaIds');

        // Holds the actual File objects the user has picked so far (persists across selections)
        let selectedFiles = [];
        const removedExistingIds = [];

        function activeExistingCount() {
            return existingCount - removedExistingIds.length;
        }

        function showError(msg) {
            errorEl.textContent = msg;
            errorEl.style.display = 'block';
            dropZone.classList.add('is-invalid');
            if (submitBtn) submitBtn.disabled = true;
        }

        function clearError() {
            errorEl.textContent = '';
            errorEl.style.display = 'none';
            dropZone.classList.remove('is-invalid');
            if (submitBtn) submitBtn.disabled = false;
        }

        function syncInputFiles() {
            const dt = new DataTransfer();
            selectedFiles.forEach(f => dt.items.add(f));
            input.files = dt.files;
        }

        function renderPreview() {
            preview.innerHTML = '';
            selectedFiles.forEach((file, index) => {
                const reader = new FileReader();
                reader.onload = e => {
                    const col = document.createElement('div');
                    col.className = 'col-md-2 col-4 mb-2';
                    col.innerHTML = `
                    <div class="position-relative">
                        <img src="${e.target.result}" class="img-fluid rounded border">
                        <button type="button" class="btn btn-sm btn-danger preview-remove-btn" data-index="${index}" aria-label="Remove image" title="Remove image">&times;</button>
                    </div>`;
                    preview.appendChild(col);
                };
                reader.readAsDataURL(file);
            });
        }

        function isDuplicate(file) {
            return selectedFiles.some(f =>
                f.name === file.name && f.size === file.size && f.lastModified === file.lastModified
            );
        }

        function validateAndAppend(fileList) {
            clearError();

            const incoming = Array.from(fileList).filter(f => !isDuplicate(f));
            if (!incoming.length) return;

            const totalAfter = activeExistingCount() + selectedFiles.length + incoming.length;

            if (totalAfter > maxPhotos) {
                showError(`Upgrade your plan to upload more images. Your plan allows up to ${maxPhotos} photo${maxPhotos !== 1 ? 's' : ''}, but you're trying to have ${totalAfter}.`);
                return;
            }

            for (const file of incoming) {
                if (!allowedTypes.includes(file.type)) {
                    showError(`"${file.name}" is not a supported format. Please use .jpg, .jpeg, .png or .webp.`);
                    return;
                }
                if (file.size > maxSizeMB * 1024 * 1024) {
                    showError(`"${file.name}" is larger than ${maxSizeMB}MB.`);
                    return;
                }
            }

            selectedFiles = selectedFiles.concat(incoming);
            syncInputFiles();
            renderPreview();
        }

        // Click to open file dialog
        dropZone.addEventListener('click', () => input.click());
        dropZone.addEventListener('keydown', e => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                input.click();
            }
        });

        // Native input change (appends rather than replaces)
        input.addEventListener('change', () => {
            validateAndAppend(input.files);
        });

        // Drag & drop
        ['dragenter', 'dragover'].forEach(evt =>
            dropZone.addEventListener(evt, e => {
                e.preventDefault();
                dropZone.classList.add('is-dragover');
            })
        );
        ['dragleave', 'drop'].forEach(evt =>
            dropZone.addEventListener(evt, e => {
                e.preventDefault();
                dropZone.classList.remove('is-dragover');
            })
        );
        dropZone.addEventListener('drop', e => {
            const dt = e.dataTransfer;
            if (dt && dt.files && dt.files.length) {
                validateAndAppend(dt.files);
            }
        });

        // Paste support
        dropZone.addEventListener('paste', e => {
            const items = e.clipboardData ? e.clipboardData.files : null;
            if (items && items.length) {
                validateAndAppend(items);
            }
        });

        // Remove a newly-selected (not-yet-uploaded) file
        preview.addEventListener('click', e => {
            const btn = e.target.closest('.preview-remove-btn');
            if (!btn) return;
            const idx = parseInt(btn.dataset.index, 10);
            selectedFiles.splice(idx, 1);
            syncInputFiles();
            renderPreview();
            clearError();
            // required attr only matters when there are no existing images at all
            if (selectedFiles.length === 0 && activeExistingCount() === 0) {
                input.required = true;
            }
        });

        // Remove an existing (already-uploaded) image
        if (existingMediaWrap) {
            existingMediaWrap.addEventListener('click', e => {
                const btn = e.target.closest('.existing-remove-btn');
                if (!btn) return;
                const mediaId = btn.dataset.mediaId;
                const col = btn.closest('[data-existing-id]');
                if (col) col.remove();
                removedExistingIds.push(mediaId);
                removedIdsInput.value = removedExistingIds.join(',');
                clearError();
                if (selectedFiles.length === 0 && activeExistingCount() === 0) {
                    input.required = true;
                }
            });
        }
    })();
</script>