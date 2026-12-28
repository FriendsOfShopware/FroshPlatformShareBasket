import template from './frosh-share-basket-items-modal.html.twig';

const { Component, Context } = Shopware;
const { Criteria } = Shopware.Data;

Component.register('frosh-share-basket-items-modal', {
    template,

    inject: ['repositoryFactory'],

    emits: ['modal-close'],

    props: {
        basket: {
            type: Object,
            required: true,
        },
    },

    data() {
        return {
            isLoading: false,
            lineItems: null,
        };
    },

    computed: {
        lineItemRepository() {
            return this.repositoryFactory.create(
                'frosh_share_basket_line_item'
            );
        },

        lineItemCriteria() {
            const criteria = new Criteria(1, 25);
            criteria.addFilter(
                Criteria.equals('shareBasketId', this.basket.id)
            );
            criteria.addAssociation('product');

            return criteria;
        },

        columns() {
            return [
                {
                    property: 'product.name',
                    label: 'frosh-share-basket.list.columnProductName',
                    primary: true,
                },
                {
                    property: 'identifier',
                    label: 'frosh-share-basket.overview.columnIdentifier',
                },
                {
                    property: 'quantity',
                    label: 'frosh-share-basket.list.columnProductQuantity',
                },
            ];
        },
    },

    created() {
        this.loadLineItems();
    },

    methods: {
        async loadLineItems() {
            this.isLoading = true;

            try {
                this.lineItems = await this.lineItemRepository.search(
                    this.lineItemCriteria,
                    { ...Context.api, inheritance: true }
                );
            } finally {
                this.isLoading = false;
            }
        },
    },
});
