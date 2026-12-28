import './acl';
import './component/frosh-share-basket-items-modal';
import './page/frosh-share-basket-list';
import './page/frosh-share-basket-overview';

const { Module } = Shopware;

Module.register('frosh-share-basket', {
    type: 'plugin',
    name: 'ShareBasket',
    title: 'frosh-share-basket.general.mainMenuItemGeneral',
    description: 'frosh-share-basket.general.descriptionTextModule',
    color: '#079FDF',
    icon: 'default-shopping-paper-bag-product',

    routes: {
        list: {
            component: 'frosh-share-basket-list',
            path: 'list',
            meta: {
                privilege: 'frosh_share_basket.viewer',
            },
        },
        overview: {
            component: 'frosh-share-basket-overview',
            path: 'overview',
            meta: {
                privilege: 'frosh_share_basket.viewer',
            },
        },
    },

    navigation: [
        {
            label: 'frosh-share-basket.general.mainMenuItemGeneral',
            color: '#079FDF',
            path: 'frosh.share.basket.list',
            icon: 'default-shopping-paper-bag-product',
            parent: 'sw-marketing',
            privilege: 'frosh_share_basket.viewer',
        },
        {
            label: 'frosh-share-basket.overview.title',
            color: '#079FDF',
            path: 'frosh.share.basket.overview',
            icon: 'default-shopping-paper-bag-product',
            parent: 'sw-marketing',
            privilege: 'frosh_share_basket.viewer',
        },
    ],
});
