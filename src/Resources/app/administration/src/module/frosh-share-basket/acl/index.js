Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'permissions',
    parent: 'marketing',
    key: 'frosh_share_basket',
    roles: {
        viewer: {
            privileges: [
                'frosh_share_basket:read',
                'frosh_share_basket_line_item:read',
                'product:read',
                'sales_channel:read',
            ],
            dependencies: [],
        },
    },
});
