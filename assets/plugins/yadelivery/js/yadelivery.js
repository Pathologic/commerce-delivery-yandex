class YadeliveryPvzMap {
    constructor(containerId, center, onError) {
        this.containerId = containerId;
        this.center = center || [55.76, 37.64];
        this.containerElement = document.getElementById(containerId);
        this.map = null;
        this.clusterer = null;
        this.searchControl = null;
        this.boundsChangeTimeout = null;
        this.debounceDelay = 500;
        this._balloonOpen = false; // флаг открытого балуна
        this.onError = onError || ((msg) => alert(msg));

        // Делегирование клика по кнопке "Заберу здесь"
        document.addEventListener('click', this.onPointSelectClick.bind(this));

        this.init();
    }

    async init() {
        await ymaps.ready();

        this.map = new ymaps.Map(this.containerId, {
            center: this.center,
            zoom: 10,
            controls: ['zoomControl', 'typeSelector']
        });

        // Поисковая строка – стандартное поведение
        this.searchControl = new ymaps.control.SearchControl({
            options: {
                noPlacemark: true,
                noCentering: false,
                noPopup: true,
                provider: 'yandex#map',
                placeholderContent: 'Введите адрес для поиска'
            }
        });
        this.searchControl.events.add('load', (e) => {
            const results = this.searchControl.getResultsArray();
            if(results.length) {
                const coords = results[0].geometry.getCoordinates();
                this.map.setCenter(coords, this.map.getZoom(), { duration: 300 });
            }
        });
        this.map.controls.add(this.searchControl);

        // Отслеживание состояния балуна
        this.map.events.add('balloonopen', () => {
            this._balloonOpen = true;
        });
        this.map.events.add('balloonclose', () => {
            this._balloonOpen = false;
        });

        // Подписка на изменение видимой области с debounce
        this.map.events.add('boundschange', this.onBoundsChange.bind(this));

        // Первая загрузка точек
        setTimeout(() => this.updatePoints(), 100);
    }

    onBoundsChange(e) {
        // Если открыт балун – игнорируем изменение границ (чтобы не закрывать балун)
        if (this._balloonOpen) {
            return;
        }

        if (this.boundsChangeTimeout) {
            clearTimeout(this.boundsChangeTimeout);
            this.boundsChangeTimeout = null;
        }
        this.boundsChangeTimeout = setTimeout(() => {
            this.updatePoints();
            this.boundsChangeTimeout = null;
        }, this.debounceDelay);
    }

    async updatePoints() {
        try {
            const points = await this.fetchYandexPoints();
            this.renderPoints(points);
        } catch (error) {
            console.error('Ошибка обновления точек:', error);
        }
    }

    async fetchYandexPoints() {
        const bounds = this.map.getBounds();
        const bottomLeft = bounds[0];
        const topRight = bounds[1];

        const payload = {
            viewport: {
                bottomLeft: { lat: bottomLeft[0], lon: bottomLeft[1] },
                topRight: { lat: topRight[0], lon: topRight[1] }
            }
        };

        const url = '/commerce/delivery/yandex/points';
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });

        if (!response.ok) {
            throw new Error(`Ошибка загрузки пунктов выдачи: ${response.status}`);
        }

        const data = await response.json();
        if (!Array.isArray(data)) {
            throw new Error('Неверный формат данных от сервера');
        }
        return data;
    }

    renderPoints(points) {
        // Удаляем старый кластеризатор
        if (this.clusterer) {
            this.map.geoObjects.remove(this.clusterer);
            this.clusterer = null;
        }

        if (!Array.isArray(points) || points.length === 0) {
            return;
        }

        this.clusterer = new ymaps.Clusterer({
            preset: 'islands#invertedVioletClusterIcons',
            groupByCoordinates: false
        });

        const placemarks = points.map(point => {
            const { latitude, longitude } = point.position;
            const phone = point.phones?.[0]?.number || '';

            const placemark = new ymaps.Placemark(
                [latitude, longitude],
                {
                    balloonContentHeader: point.name || 'Пункт выдачи Яндекс',
                    balloonContentBody: `
                        <b>Адрес:</b> ${point.address?.full_address || '-'}<br/>
                        ${point.instruction ? `<p><em>${point.instruction}</em></p>` : ''}
                        <button type="button" class="btn ya-select-btn" data-point-id="${point.id}">Заберу здесь</button>
                    `,
                    hintContent: point.name || 'Пункт выдачи Яндекс'
                },
                {
                    preset: 'islands#violetIcon',
                    iconColor: '#6a32a8'
                }
            );

            placemark.properties.set('pointData', point);
            return placemark;
        });

        this.clusterer.add(placemarks);
        this.map.geoObjects.add(this.clusterer);
    }

    // Делегированный обработчик клика по кнопке "Заберу здесь"
    onPointSelectClick(e) {
        const btn = e.target.closest('.ya-select-btn');
        if (!btn) return;

        const pointId = btn.dataset.pointId;
        if (!pointId) return;
        if (!this.clusterer) return;

        const geoObjects = this.clusterer.getGeoObjects();
        const selected = geoObjects.find(obj => {
            const data = obj.properties.get('pointData');
            return data && data.id  == pointId;
        });

        if (selected) {
            const pointData = selected.properties.get('pointData');
            this.selectPoint(pointData);
            this.map.balloon.close();
        }
    }

    async selectPoint(pointData) {
        try {
            const response = await fetch('/commerce/delivery/yandex/select', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(pointData)
            });

            if (!response.ok) {
                throw new Error(`Ошибка сервера: ${response.status}`);
            }

            const result = await response.json();
            if (result.status) {
                pointData.response = result;
                const event = new CustomEvent('yadeliveryPointSelected', { detail: pointData });
                document.dispatchEvent(event);
            } else {
                this.onError('Не удалось выбрать пункт выдачи. Попробуйте другой.');
            }
        } catch (error) {
            console.error('Ошибка при выборе пункта:', error);
            this.onError('Произошла ошибка. Попробуйте ещё раз.');
        }
    }
}
