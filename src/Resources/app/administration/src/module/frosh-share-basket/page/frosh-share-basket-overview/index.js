import template from './frosh-share-basket-overview.html.twig';

const { Component, Filter } = Shopware;
const { Criteria } = Shopware.Data;

Component.register('frosh-share-basket-overview', {
    template,

    inject: ['repositoryFactory'],

    data() {
        return {
            isLoading: false,
            baskets: null,
            selectedBasket: null,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(
                this.$tc('frosh-share-basket.overview.title')
            ),
        };
    },

    computed: {
        basketRepository() {
            return this.repositoryFactory.create('frosh_share_basket');
        },

        basketCriteria() {
            const criteria = new Criteria(1, 25);
            criteria.addAssociation('salesChannel');
            criteria.addAssociation('lineItems');
            criteria.addSorting(Criteria.sort('createdAt', 'DESC'));

            return criteria;
        },

        columns() {
            return [
                {
                    property: 'basketId',
                    label: 'frosh-share-basket.overview.columnBasketId',
                    primary: true,
                },
                {
                    property: 'createdAt',
                    label: 'frosh-share-basket.overview.columnCreatedAt',
                },
                {
                    property: 'salesChannel.name',
                    label: 'frosh-share-basket.general.salesChannel',
                },
                {
                    property: 'saveCount',
                    label: 'frosh-share-basket.list.columnProductSaveCount',
                },
                {
                    property: 'lineItems',
                    label: 'frosh-share-basket.overview.columnLineItems',
                    sortable: false,
                },
            ];
        },

        dateFilter() {
            return Filter.getByName('date');
        },
    },

    created() {
        this.loadBaskets();
    },

    methods: {
        async loadBaskets() {
            this.isLoading = true;

            try {
                this.baskets = await this.basketRepository.search(
                    this.basketCriteria
                );
            } finally {
                this.isLoading = false;
            }
        },
    },
});
