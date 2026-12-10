@extends('templates.layout')

@section('CSSown')
<link rel="stylesheet" href="{{ asset('css/bhw/announcements.css') }}">
<link rel="stylesheet" href="{{ asset('css/bhw/shared-ui.css') }}">
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    .announcement-card { cursor: pointer; }
    .announcement-card[hidden] { display: none !important; }
    .announcement-card-actions { display:flex; justify-content:flex-end; gap:8px; margin-top:14px; }
    #announcementSearchEmpty { padding: 20px; color: #64748b; text-align: center; }
    .announcement-modal { position:fixed; inset:0; z-index:10000; display:none; align-items:center; justify-content:center; padding:20px; background:rgba(15,23,42,.62); }
    .announcement-modal.open { display:flex; }
    .announcement-modal-dialog {
        width: min(100%, 600px);
        max-height: calc(100dvh - 32px);
        box-sizing: border-box;
        overflow: auto;
        overscroll-behavior: contain;
        padding: clamp(16px, 5vw, 24px);
        border: 1px solid var(--theme-border, #d6dbea);
        border-radius: 18px;
        background: var(--theme-surface, #fff);
        color: var(--theme-text, #172033);
        box-shadow: 0 16px 42px rgba(15, 23, 42, .23);
    }
    .announcement-modal-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }
    .announcement-modal-header h2 { margin: 5px 0 0; line-height: 1.28; overflow-wrap: anywhere; }
    #announcementDetailModal .announcement-modal-close {
        --bheams-action-background: transparent;
        --bheams-action-hover: var(--theme-hover, #eef2f9);
        --bheams-action-border: transparent;
        --bheams-action-ink: var(--theme-text, #172033);
        display: grid;
        flex: none;
        place-items: center;
        width: 44px;
        min-height: 44px !important;
        padding: 0;
        color: var(--theme-text, #172033);
        background: transparent;
        border: 0;
        font-size: 21px;
        cursor: pointer;
    }
    .announcement-modal-meta { color: var(--theme-muted, #475569); font-size: .8125rem; }
    .announcement-detail-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; }
    .announcement-detail-meta .announcement-tag {
        margin: 0;
        background: var(--theme-raised, #edf1fc);
        color: var(--theme-link, #1c438b);
        font-size: .75rem;
    }
    .announcement-detail-body { display: grid; gap: 14px; margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--theme-border, #dce4ee); }
    .announcement-modal-description { margin: 0; color: var(--theme-text, #334155); line-height: 1.6; white-space: pre-wrap; overflow-wrap: anywhere; }
    .announcement-modal-images { display: grid; gap: 14px; }
    .announcement-modal-images[hidden] { display: none; }
    .announcement-image-item { display: grid; gap: 8px; min-width: 0; }
    .announcement-modal-images img {
        display: block;
        width: 100%;
        height: auto;
        max-height: 62dvh;
        aspect-ratio: auto;
        object-fit: contain;
        border-radius: 10px;
        background: var(--theme-raised, #eef1f7);
    }
    #announcementDetailModal .announcement-image-change {
        --bheams-action-background: var(--theme-surface, #fff);
        --bheams-action-hover: var(--theme-hover, #eef2f9);
        --bheams-action-border: var(--theme-border, #d6dbea);
        --bheams-action-ink: var(--theme-text, #172033);
        width: 100%;
        min-height: 44px !important;
    }
    .announcement-detail-date {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 10px 12px;
        border-radius: 10px;
        background: var(--theme-raised, #eef1f7);
        color: var(--theme-muted, #475569);
        font-size: .8125rem;
    }
    .announcement-detail-date i { color: var(--theme-link, #1749ad); font-size: 17px; }
    .picture-confirm-dialog { width:min(720px,100%); max-height:90vh; overflow:auto; padding:24px; border-radius:14px; background:#fff; box-shadow:0 24px 70px rgba(15,23,42,.3); }
    .picture-confirm-dialog h3 { margin:0 0 6px; color:#172033; }
    .picture-confirm-compare { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:14px; margin:16px 0; }
    .picture-confirm-compare figure { margin:0; }
    .picture-confirm-compare figcaption { margin-bottom:6px; color:#64748b; font-size:13px; font-weight:600; }
    .picture-confirm-compare img { width:100%; aspect-ratio:4/3; object-fit:contain; border-radius:9px; border:1px solid #e2e8f0; background:var(--theme-raised, #eef1f7); }
    .picture-confirm-actions { display:flex; justify-content:flex-end; gap:10px; }
</style>
@endsection

@section('content')

@if(session('success'))
    <div class="success-message">
        {{ session('success') }}
    </div>
@endif

@if(session('error'))
    <div class="error-message">
        {{ session('error') }}
    </div>
@endif

<div class="bhw-announcements-page">
<div class="page-top">
        <div class="page-title">
            <h1>Announcements</h1>
            <p>Post, manage, and publish important health-related announcements for citizens.</p>
        </div>
        <a href="{{ route('announcements.create') }}" class="btn-primary" data-ui-action="primary">
    <i class="bx bx-plus" aria-hidden="true"></i> Post Announcement
</a>
    </div>

    <div class="summary">
    <div class="summary-card">
        <span>Total Posts</span>
        <strong>{{ $totalPosts }}</strong>
    </div>

    <div class="summary-card">
        <span>This Month</span>
        <strong>{{ $thisMonth }}</strong>
    </div>

    <div class="summary-card">
        <span>Urgent Alerts</span>
        <strong>{{ $urgentAlerts }}</strong>
    </div>
</div>

    <div class="toolbar announcement-toolbar">
        <div class="bhw-search-field">
            <i class="bx bx-search" aria-hidden="true"></i>
            <input type="search" id="announcementSearch" placeholder="Search announcement title" aria-label="Search announcement titles">
        </div>
        <select id="announcementCategoryFilter" aria-label="Filter announcements by category">
            <option value="">All Categories</option>
            @foreach($announcements->pluck('category')->filter()->unique()->sort() as $category)
                <option value="{{ $category }}">{{ $category }}</option>
            @endforeach
        </select>
    </div>

    <div class="announcement-list">

@foreach($announcements as $a)

    <div class="announcement-card" data-announcement-title="{{ $a->title }}" data-announcement-category="{{ $a->category }}" data-announcement-date="{{ $a->created_at->format('M d, Y') }}" data-announcement-timestamp="{{ $a->created_at->toIso8601String() }}" data-announcement-posted-at="{{ $a->created_at->format('F j, Y g:i A') }}" data-announcement-description="{{ $a->description }}" data-announcement-id="{{ $a->id }}" data-announcement-images='@json($a->images->map(fn ($image) => ["id" => $image->id, "url" => $image->url])->values())'>

        <div class="announcement-content">

            <div class="announcement-card-meta">
                <span class="announcement-tag">{{ $a->category }}</span>
                <time datetime="{{ $a->created_at->toDateString() }}">{{ $a->created_at->format('M d, Y') }}</time>
            </div>

            <div class="announcement-title">
                {{ $a->title }}
            </div>

            <div class="announcement-date">
                <i class="bx bx-calendar" aria-hidden="true"></i>
                <time datetime="{{ $a->created_at->toIso8601String() }}">Posted {{ $a->created_at->format('M d, Y g:i A') }}</time>
            </div>

            <div class="announcement-desc">
                {{ $a->description }}
            </div>

            <div class="announcement-card-actions">
                <button type="button" class="btn-primary announcement-view-button" data-ui-action="primary">View Details</button>
                <form method="POST" action="{{ route('announcements.destroy', $a->id) }}" data-csp-stop-click data-confirm-message="Archive this announcement? You can restore it from Archive.">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-secondary announcement-archive-button" data-ui-action="secondary"><i class="bx bx-archive-in" aria-hidden="true"></i> Archive</button>
                </form>
            </div>

        </div>

    </div>

@endforeach

</div>
<p id="announcementSearchEmpty" hidden>No announcements match these filters.</p>
</div>

<div id="announcementDetailModal" class="announcement-modal" role="dialog" aria-modal="true" aria-labelledby="announcementModalTitle">
    <div class="announcement-modal-dialog">
        <div class="announcement-modal-header">
            <div>
                <div class="announcement-modal-meta announcement-detail-meta">
                    <span id="announcementModalCategory" class="announcement-tag"></span>
                    <time id="announcementModalMeta"></time>
                </div>
                <h2 id="announcementModalTitle"></h2>
            </div>
            <button type="button" class="announcement-modal-close" aria-label="Close" data-ui-action="secondary"><i class="bx bx-x" aria-hidden="true"></i></button>
        </div>
        <div class="announcement-detail-body">
            <div id="announcementModalImages" class="announcement-modal-images" hidden></div>
            <div class="announcement-detail-date">
                <i class="bx bx-calendar" aria-hidden="true"></i>
                <time id="announcementModalDate"></time>
            </div>
            <p id="announcementModalDescription" class="announcement-modal-description"></p>
        </div>
    </div>
</div>

<div id="pictureConfirmModal" class="announcement-modal" role="dialog" aria-modal="true" aria-labelledby="pictureConfirmTitle" style="z-index:10001;">
    <form id="pictureConfirmForm" class="picture-confirm-dialog" method="POST" enctype="multipart/form-data">
        @csrf
        <h3 id="pictureConfirmTitle">Change this picture?</h3>
        <p class="announcement-modal-meta">Review the new picture before saving. The current picture will be replaced.</p>
        <div class="picture-confirm-compare">
            <figure><figcaption>Current</figcaption><img id="pictureConfirmCurrent" alt="Current picture"></figure>
            <figure><figcaption>New</figcaption><img id="pictureConfirmNew" alt="New picture preview"></figure>
        </div>
        <p id="pictureConfirmError" class="announcement-modal-meta" style="color:#b91c1c;" hidden></p>
        <input type="file" name="image" id="pictureConfirmFile" accept="image/jpeg,image/png,image/gif,image/webp" hidden>
        <div class="picture-confirm-actions">
            <button type="button" class="btn-secondary" id="pictureConfirmCancel" data-ui-action="secondary">Cancel</button>
            <button type="submit" class="btn-primary" id="pictureConfirmSubmit" data-ui-action="primary">Confirm change</button>
        </div>
    </form>
</div>
<input type="file" id="pictureChooser" accept="image/jpeg,image/png,image/gif,image/webp" hidden>

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('announcementDetailModal');
    const searchInput = document.getElementById('announcementSearch');
    const categoryFilter = document.getElementById('announcementCategoryFilter');
    const emptyMessage = document.getElementById('announcementSearchEmpty');
    const cards = Array.from(document.querySelectorAll('.announcement-card'));
    const title = document.getElementById('announcementModalTitle');
    const detailCategory = document.getElementById('announcementModalCategory');
    const meta = document.getElementById('announcementModalMeta');
    const date = document.getElementById('announcementModalDate');
    const description = document.getElementById('announcementModalDescription');
    const images = document.getElementById('announcementModalImages');
    const closeDetail = modal.querySelector('.announcement-modal-close');
    const detailDialog = modal.querySelector('.announcement-modal-dialog');
    let detailOpener = null;

    function closeModal() {
        if (!modal.classList.contains('open')) return;
        modal.classList.remove('open');
        detailOpener?.focus();
    }

    function filterAnnouncements() {
        const search = searchInput.value.trim().toLocaleLowerCase();
        const category = categoryFilter.value.toLocaleLowerCase();
        let visibleCount = 0;

        cards.forEach(card => {
            const matchesSearch = card.dataset.announcementTitle.toLocaleLowerCase().includes(search);
            const matchesCategory = !category || card.dataset.announcementCategory.toLocaleLowerCase() === category;
            card.hidden = !(matchesSearch && matchesCategory);
            if (!card.hidden) visibleCount++;
        });

        emptyMessage.hidden = visibleCount > 0;
    }

    searchInput.addEventListener('input', filterAnnouncements);
    categoryFilter.addEventListener('change', filterAnnouncements);

    cards.forEach(card => {
        card.addEventListener('click', function () {
            title.textContent = card.dataset.announcementTitle;
            detailCategory.textContent = card.dataset.announcementCategory || 'General';
            meta.dateTime = date.dateTime = card.dataset.announcementTimestamp;
            meta.textContent = `Posted ${card.dataset.announcementDate}`;
            date.textContent = `Published ${card.dataset.announcementPostedAt}`;
            description.textContent = card.dataset.announcementDescription;
            images.replaceChildren();
            const photos = JSON.parse(card.dataset.announcementImages || '[]');
            images.hidden = photos.length === 0;
            photos.forEach((item, index) => {
                const wrapper = document.createElement('div');
                wrapper.className = 'announcement-image-item';
                const image = document.createElement('img');
                image.src = item.url;
                image.alt = photos.length === 1 ? card.dataset.announcementTitle : `${card.dataset.announcementTitle}, picture ${index + 1}`;
                const change = document.createElement('button');
                change.type = 'button';
                change.className = 'announcement-image-change';
                change.dataset.uiAction = 'secondary';
                const icon = document.createElement('i');
                icon.className = 'bx bx-image-add';
                icon.setAttribute('aria-hidden', 'true');
                change.append(icon, 'Change picture');
                change.addEventListener('click', () => startPictureChange(card.dataset.announcementId, item));
                wrapper.append(image, change);
                images.appendChild(wrapper);
            });
            detailOpener = card.querySelector('.announcement-view-button');
            modal.classList.add('open');
            detailDialog.scrollTop = 0;
            closeDetail.focus({ preventScroll: true });
        });
    });

    const confirmModal = document.getElementById('pictureConfirmModal');
    const confirmForm = document.getElementById('pictureConfirmForm');
    const chooser = document.getElementById('pictureChooser');
    const confirmFile = document.getElementById('pictureConfirmFile');
    const confirmCurrent = document.getElementById('pictureConfirmCurrent');
    const confirmNew = document.getElementById('pictureConfirmNew');
    const confirmError = document.getElementById('pictureConfirmError');
    const confirmSubmit = document.getElementById('pictureConfirmSubmit');
    const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    const updateUrlTemplate = @json(route('announcements.images.update', ['announcement' => '__A__', 'image' => '__I__']));
    let pendingItem = null;
    let pendingAnnouncementId = null;
    let previewUrl = null;

    function startPictureChange(announcementId, item) {
        pendingAnnouncementId = announcementId;
        pendingItem = item;
        chooser.value = '';
        chooser.click();
    }

    function closeConfirm() {
        confirmModal.classList.remove('open');
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
        confirmNew.removeAttribute('src');
        chooser.value = '';
    }

    chooser.addEventListener('change', function () {
        const file = chooser.files[0];
        if (!file) return;

        let error = '';
        if (!allowedTypes.includes(file.type)) error = 'Please choose a JPG, PNG, GIF or WEBP image.';
        else if (file.size > 5 * 1024 * 1024) error = 'The image must be 5 MB or smaller.';

        const transfer = new DataTransfer();
        transfer.items.add(file);
        confirmFile.files = transfer.files;

        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = URL.createObjectURL(file);
        confirmNew.src = previewUrl;
        confirmCurrent.src = pendingItem.url;
        confirmError.textContent = error;
        confirmError.hidden = !error;
        confirmSubmit.disabled = !!error;
        confirmForm.action = updateUrlTemplate.replace('__A__', pendingAnnouncementId).replace('__I__', pendingItem.id);
        confirmModal.classList.add('open');
    });

    document.getElementById('pictureConfirmCancel').addEventListener('click', closeConfirm);
    confirmModal.addEventListener('click', event => { if (event.target === confirmModal) closeConfirm(); });
    confirmForm.addEventListener('submit', () => { confirmSubmit.disabled = true; });

    closeDetail.addEventListener('click', closeModal);
    modal.addEventListener('click', event => { if (event.target === modal) closeModal(); });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        if (confirmModal.classList.contains('open')) closeConfirm(); else closeModal();
    });
    filterAnnouncements();
});
</script>

@endsection
