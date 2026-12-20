(function () {

    'use strict';

    function initializeInsuranceCards() {

        const viewer = document.getElementById(
            'icViewer'
        );

        const image = document.getElementById(
            'icViewerImage'
        );

        const title = document.getElementById(
            'icViewerTitle'
        );

        const zoomValue = document.getElementById(
            'icZoomValue'
        );

        if (!viewer || !image) {
            return;
        }

        let zoom = 100;
        let rotation = 0;

        function updateTransform() {

            image.style.transform =
                'rotate(' + rotation + 'deg) ' +
                'scale(' + zoom / 100 + ')';

            zoomValue.textContent = zoom + '%';
        }

        function resetViewer() {

            zoom = 100;
            rotation = 0;

            updateTransform();
        }

        document.querySelectorAll(
            '[data-card-preview]'
        ).forEach(function (button) {

            button.addEventListener(
                'click',
                function () {

                    resetViewer();

                    image.src =
                        button.dataset.cardPreview;

                    title.textContent =
                        button.dataset.cardTitle
                        || 'Insurance Card';

                    viewer.showModal();
                }
            );
        });

        document.getElementById(
            'icZoomIn'
        )?.addEventListener('click', function () {

            zoom = Math.min(zoom + 25, 300);

            updateTransform();
        });

        document.getElementById(
            'icZoomOut'
        )?.addEventListener('click', function () {

            zoom = Math.max(zoom - 25, 50);

            updateTransform();
        });

        document.getElementById(
            'icRotate'
        )?.addEventListener('click', function () {

            rotation = (rotation + 90) % 360;

            updateTransform();
        });

        document.getElementById(
            'icReset'
        )?.addEventListener('click', resetViewer);

        document.getElementById(
            'icClose'
        )?.addEventListener('click', function () {

            viewer.close();
        });

        viewer.addEventListener(
            'close',
            function () {

                image.removeAttribute('src');

                resetViewer();
            }
        );

        viewer.addEventListener(
            'click',
            function (event) {

                if (event.target === viewer) {

                    const rect =
                        viewer.getBoundingClientRect();

                    const outside =
                        event.clientX < rect.left ||
                        event.clientX > rect.right ||
                        event.clientY < rect.top ||
                        event.clientY > rect.bottom;

                    if (outside) {
                        viewer.close();
                    }
                }
            }
        );
    }

    if (document.readyState === 'loading') {

        document.addEventListener(
            'DOMContentLoaded',
            initializeInsuranceCards
        );

    } else {

        initializeInsuranceCards();
    }

})();