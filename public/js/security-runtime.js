(() => {
    'use strict';
    const nonce = document.querySelector('meta[name="csp-nonce"]')?.content || '';
    // ApexCharts and FullCalendar must nonce their generated style elements too.
    window.Apex = window.Apex || {};
    window.Apex.chart = { ...window.Apex.chart, nonce };

    const names = [
        'openAddModal', 'closeAddModal', 'closeEditModal', 'openCategoryModal',
        'openCatalogModal', 'closeCategoryModal', 'resetCategoryForm', 'closeCatalogModal',
        'closeDepositModal', 'closeModal', 'closeCitizenSuccessPopup', 'enableEdit',
        'handlePreSaveCheck', 'disableEdit', 'closeDeceasedModal', 'openFamilyRegistrationModal',
        'closeFamilyRegistrationModal', 'closeFamilyModal', 'openCitizenPicker', 'closeCitizenPicker',
        'filterCitizens', 'closeSubgroupPicker', 'filterSubgroups', 'resetFamilySubgroupFilter',
    ];
    const actions = Object.create(null);
    names.forEach(name => { actions[name] = () => window[name](); });
    Object.assign(actions, {
        submitForm: element => element.form.submit(),
        requestSubmitForm: element => element.form.requestSubmit(),
        printPage: () => window.print(),
        chooseCitizenImport: () => document.getElementById('excelFileInput').click(),
        submitCitizenImport: () => document.getElementById('importForm').requestSubmit(),
        dismissFamilyAlert: () => document.getElementById('familyPageAlert')?.remove(),
        openFamilyModal: element => window.openFamilyModal(element),
        openResetModal: element => window.openResetModal(element),
        openEditModal: element => window.openEditModal(element.dataset.editId, element.dataset.editName,
            element.dataset.editEmail, element.dataset.editUsername, element.dataset.editRole),
        openDepositModalForItem: element => window.openDepositModalForItem(element.dataset.itemName, element.dataset.supplyId),
        editCategory: element => window.editCategory(element.dataset.categoryId, element.dataset.categoryName),
        printCitizenSection: element => window.printCitizenSection(element.dataset.cspArg),
        openSubgroupPicker: element => window.openSubgroupPicker(element.dataset.cspArg),
        openPermissionModal: element => window.openPermissionModal(element.dataset.cspArg),
        closePermissionModal: element => window.closePermissionModal(element.dataset.cspArg),
        handleModalBackdrop: (element, event) => window.handleModalBackdrop(event, element.dataset.cspArg),
        togglePackRow: element => window.togglePackRow(element.dataset.cspArg, element),
        changeCitizenPage: element => window.changeCitizenPage(Number(element.dataset.cspArg)),
        changeSubgroupPage: element => window.changeSubgroupPage(Number(element.dataset.cspArg)),
    });
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-csp-action]').forEach(element => {
            const action = actions[element.dataset.cspAction];
            const event = element.dataset.cspEvent || 'click';
            if (!action || !['click', 'change', 'input'].includes(event)) return;
            element.addEventListener(event, eventObject => action(element, eventObject));
        });
        document.querySelectorAll('[data-csp-stop-click]').forEach(element => {
            element.addEventListener('click', event => event.stopPropagation());
        });
        document.querySelectorAll('img[data-csp-fallback-src]').forEach(image => {
            let replaced = false;
            const replace = () => {
                if (replaced) return;
                replaced = true;
                image.src = image.dataset.cspFallbackSrc;
                image.classList.add('is-logo');
            };
            image.addEventListener('error', replace, { once: true });
            if (image.complete && image.naturalWidth === 0) replace();
        });
    });
})();
