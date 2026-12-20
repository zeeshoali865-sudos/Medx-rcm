(function () {

    'use strict';

    function initializeDocuments() {

        const category = document.getElementById(
            'docCategory'
        );

        const insuranceFields = document.getElementById(
            'docInsuranceFields'
        );

        const insurance = document.getElementById(
            'docInsurance'
        );

        const side = document.getElementById(
            'docSide'
        );

        const file = document.getElementById(
            'docFile'
        );

        const info = document.getElementById(
            'docFileInfo'
        );

        const dropzone = document.getElementById(
            'docDropzone'
        );

        const title = document.getElementById(
            'docTitle'
        );

        function updateCategory() {

            if (!category || !insuranceFields) {
                return;
            }

            const option =
                category.options[category.selectedIndex];

            const isInsurance =
                option?.dataset.slug === 'insurance_card';

            insuranceFields.hidden = !isInsurance;

            if (insurance) {
                insurance.required = isInsurance;
                insurance.disabled = !isInsurance;
            }

            if (side) {
                side.disabled = !isInsurance;
            }
        }

        category?.addEventListener(
            'change',
            updateCategory
        );

        updateCategory();

        function updateFile() {

            if (!file || !info) {
                return;
            }

            const selected = file.files[0];

            file.setCustomValidity('');

            if (!selected) {
                info.hidden = true;
                return;
            }

            const maxSize = 10 * 1024 * 1024;

            if (selected.size > maxSize) {

                file.setCustomValidity(
                    'Maximum file size is 10 MB.'
                );

                info.hidden = false;

                info.textContent =
                    'File exceeds the 10 MB limit.';

                return;
            }

            if (!/\.(pdf|jpg|jpeg|png)$/i.test(
                selected.name
            )) {

                file.setCustomValidity(
                    'Only PDF, JPG and PNG files are allowed.'
                );

                info.hidden = false;

                info.textContent =
                    'Unsupported file format.';

                return;
            }

            const size =
                (selected.size / 1024 / 1024)
                    .toFixed(2);

            info.hidden = false;

            info.textContent =
                selected.name + ' | ' + size + ' MB';

            if (title && !title.value.trim()) {

                title.value = selected.name
                    .replace(/\.[^.]+$/, '')
                    .replace(/[_-]/g, ' ')
                    .substring(0, 200);
            }
        }

        file?.addEventListener(
            'change',
            updateFile
        );

        dropzone?.addEventListener(
            'dragover',
            function () {

                dropzone.classList.add(
                    'doc-dragging'
                );
            }
        );

        dropzone?.addEventListener(
            'dragleave',
            function () {

                dropzone.classList.remove(
                    'doc-dragging'
                );
            }
        );

        dropzone?.addEventListener(
            'drop',
            function () {

                dropzone.classList.remove(
                    'doc-dragging'
                );
            }
        );
    }

    if (document.readyState === 'loading') {

        document.addEventListener(
            'DOMContentLoaded',
            initializeDocuments
        );

    } else {

        initializeDocuments();
    }

})();