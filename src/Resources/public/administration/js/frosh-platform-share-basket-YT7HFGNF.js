(()=>{Shopware.Service("privileges").addPrivilegeMappingEntry({category:"permissions",parent:"marketing",key:"frosh_share_basket",roles:{viewer:{privileges:["frosh_share_basket:read","frosh_share_basket_line_item:read","product:read","sales_channel:read"],dependencies:[]}}});var r=`{% block frosh_share_basket_items_modal %}
    <sw-modal
        :title="basket.basketId"
        :is-loading="isLoading"
        @modal-close="$emit('modal-close')"
    >
        {% block frosh_share_basket_items_modal_grid %}
            <sw-entity-listing
                v-if="lineItems"
                :items="lineItems"
                :repository="lineItemRepository"
                :columns="columns"
                :full-page="false"
                :show-selection="false"
                :show-actions="false"
                :show-settings="false"
                :allow-column-edit="false"
                :allow-inline-edit="false"
            >
                <template #column-product.name="{ item }">
                    {{ (item.type === 'product' && item.product?.translated?.name) || item.identifier }}
                </template>
            </sw-entity-listing>
        {% endblock %}
    </sw-modal>
{% endblock %}
`;var{Component:c,Context:d}=Shopware,{Criteria:i}=Shopware.Data;c.register("frosh-share-basket-items-modal",{template:r,inject:["repositoryFactory"],emits:["modal-close"],props:{basket:{type:Object,required:!0}},data(){return{isLoading:!1,lineItems:null}},computed:{lineItemRepository(){return this.repositoryFactory.create("frosh_share_basket_line_item")},lineItemCriteria(){let e=new i(1,25);return e.addFilter(i.equals("shareBasketId",this.basket.id)),e.addAssociation("product"),e},columns(){return[{property:"product.name",label:"frosh-share-basket.list.columnProductName",primary:!0},{property:"identifier",label:"frosh-share-basket.overview.columnIdentifier"},{property:"quantity",label:"frosh-share-basket.list.columnProductQuantity"}]}},created(){this.loadLineItems()},methods:{async loadLineItems(){this.isLoading=!0;try{this.lineItems=await this.lineItemRepository.search(this.lineItemCriteria,{...d.api,inheritance:!0})}finally{this.isLoading=!1}}}});var o=`{% block frosh_share_basket_list %}
    <sw-page class="frosh-share-basket-list">
        {% block frosh_share_basket_list_content %}
        <template #content>
            {% block frosh_share_basket_list_grid %}
            <sw-data-grid
                v-if="items"
                :dataSource="items"
                :showSelection="false"
                :showActions="false"
                :sortBy="sortBy"
                :sortDirection="sortDirection"
                :columns="columns"
                @column-sort="onSortColumn"
            >
                {% block frosh_share_basket_list_grid_columns %}
                            {% block frosh_share_basket_list_grid_columns_save_count %}
                <template #column-saveCount="{ item }">
                                    {% block frosh_share_basket_list_grid_columns_save_count_content %}
                                        {{ item.saveCount }} x
                                    {% endblock %}
                                </template>
                {% endblock %}
                        {% endblock %}
                <template #pagination>
                    {% block frosh_share_basket_list_grid_pagination %}
                    <sw-pagination
                        :page="page"
                        :limit="limit"
                        :total="total"
                        :total-visible="7"
                        @page-change="onPageChange"
                    >
                                </sw-pagination>
                    {% endblock %}
                </template>
            </sw-data-grid>
            {% endblock %}

                {% block frosh_share_basket_list_grid_loader %}
            <sw-loader
                v-if="isLoading"
                deprecated
            ></sw-loader>
            {% endblock %}
        </template>
        {% endblock %}

        {% block frosh_share_basket_list_sidebar %}
        <template #sidebar>
            <sw-sidebar>
                {% block frosh_share_basket_list_sidebar_refresh %}
                <sw-sidebar-item
                    icon="regular-undo"
                    :title="$tc('frosh-share-basket.list.titleSidebarItemRefresh')"
                    @click="onRefresh"
                >
                        </sw-sidebar-item>
                {% endblock %}

                    {% block frosh_share_basket_list_sidebar %}
                <sw-sidebar-item
                    ref="filterSideBar"
                    icon="regular-filter"
                    :title="$tc('frosh-share-basket.list.titleSidebarItemFilter')"
                    @sw-sidebar-item-close-content="closeContent"
                    @click="closeContent"
                >
                    {% block frosh_share_basket_list_sidebar_filter_sales_channel %}
                    <sw-sidebar-collapse>
                        <template #header>
                            {{ $tc('frosh-share-basket.general.salesChannel') }}
                        </template>

                        <template #content>
                            {% block frosh_share_basket_list_sidebar_filter_sales_channel_items %}
                            <div v-for="(item, index) in salesChannelFilters">
                                <sw-newsletter-recipient-filter-switch
                                    :id="item.id"
                                    group="sales_channel_id"
                                    :label="item.translated.name"
                                    @update:value="onChange"
                                />
                            </div>
                            {% endblock %}
                        </template>
                    </sw-sidebar-collapse>
                    {% endblock %}
                </sw-sidebar-item>
                {% endblock %}
            </sw-sidebar>
        </template>
        {% endblock %}
    </sw-page>
{% endblock %}`;var{Component:p,Mixin:b}=Shopware,{Criteria:s}=Shopware.Data;p.register("frosh-share-basket-list",{template:o,inject:["repositoryFactory","syncService","localeToLanguageService"],mixins:[b.getByName("listing")],data(){return{isLoading:!1,items:null,languageId:localStorage.getItem("sw-admin-current-language"),total:0,sortBy:"saveCount",sortDirection:"DESC",filterSidebarIsOpen:!1,salesChannelFilters:[],internalFilters:{}}},metaInfo(){return{title:this.$createTitle()}},computed:{columns(){return[{property:"productName",label:"frosh-share-basket.list.columnProductName",allowResize:!0,primary:!0},{property:"productNumber",label:"frosh-share-basket.list.columnProductNumber",allowResize:!0},{property:"saveCount",label:"frosh-share-basket.list.columnProductSaveCount",allowResize:!0},{property:"totalQuantity",label:"frosh-share-basket.list.columnProductQuantity",allowResize:!0}]},salesChannelStore(){return this.repositoryFactory.create("sales_channel")}},created(){this.createdComponent()},methods:{createdComponent(){let e=new s(1,100),t=localStorage.getItem("sw-admin-locale");this.salesChannelStore.search(e,Shopware.Context.api).then(a=>{this.salesChannelFilters=a}),this.localeToLanguageService.localeToLanguage(t).then(a=>{this.languageId=a,this.getList()})},handleBooleanFilter(e){if(Array.isArray(this[e.group])||(this[e.group]=[]),!e.value){this[e.group]=this[e.group].filter(t=>t!==e.id),this[e.group].length>0?this.internalFilters[e.group]=s.equalsAny(e.group,this[e.group]):delete this.internalFilters[e.group];return}this[e.group].push(e.id),this.internalFilters[e.group]=s.equalsAny(e.group,this[e.group])},onChange(e){e===null&&(e=[]),this.handleBooleanFilter(e),this.getList()},closeContent(){if(this.filterSidebarIsOpen){this.$refs.filterSideBar.closeContent(),this.filterSidebarIsOpen=!1;return}this.$refs.filterSideBar.openContent(),this.filterSidebarIsOpen=!0},getList(){this.isLoading=!0;let e=new s(this.page,this.limit,this.term);return e.languageId=this.languageId,e.addSorting(s.sort(this.sortBy,this.sortDirection)),Object.values(this.internalFilters).forEach(t=>{e.addFilter(t)}),this.syncService.httpClient.post("/frosh/sharebasket/statistics",e,{headers:this.syncService.getBasicHeaders()}).then(t=>{this.items=t.data.data,this.total=t.data.total,this.isLoading=!1}).catch(()=>{this.isLoading=!1})}}});var l=`{% block frosh_share_basket_overview %}
    <sw-page class="frosh-share-basket-overview">
        {% block frosh_share_basket_overview_header %}
            <template #smart-bar-header>
                <h2>{{ $tc('frosh-share-basket.overview.title') }}</h2>
            </template>
        {% endblock %}

        {% block frosh_share_basket_overview_content %}
            <template #content>
                {% block frosh_share_basket_overview_grid %}
                    <sw-entity-listing
                        v-if="baskets"
                        :items="baskets"
                        :repository="basketRepository"
                        :columns="columns"
                        :show-selection="false"
                        :show-actions="false"
                        :show-settings="false"
                        :allow-column-edit="false"
                        :allow-inline-edit="false"
                        sort-by="createdAt"
                        sort-direction="DESC"
                    >
                        <template #column-basketId="{ item }">
                            <a href="#" @click.prevent="selectedBasket = item">
                                {{ item.basketId }}
                            </a>
                        </template>

                        <template #column-createdAt="{ item }">
                            {{ dateFilter(item.createdAt, { hour: '2-digit', minute: '2-digit' }) }}
                        </template>

                        <template #column-saveCount="{ item }">
                            {{ item.saveCount }} x
                        </template>

                        <template #column-lineItems="{ item }">
                            {{ item.lineItems.length }}
                        </template>
                    </sw-entity-listing>
                {% endblock %}

                <sw-loader v-if="isLoading" />

                {% block frosh_share_basket_overview_modal %}
                    <frosh-share-basket-items-modal
                        v-if="selectedBasket"
                        :basket="selectedBasket"
                        @modal-close="selectedBasket = null"
                    />
                {% endblock %}
            </template>
        {% endblock %}
    </sw-page>
{% endblock %}
`;var{Component:k,Filter:g}=Shopware,{Criteria:n}=Shopware.Data;k.register("frosh-share-basket-overview",{template:l,inject:["repositoryFactory"],data(){return{isLoading:!1,baskets:null,selectedBasket:null}},metaInfo(){return{title:this.$createTitle(this.$tc("frosh-share-basket.overview.title"))}},computed:{basketRepository(){return this.repositoryFactory.create("frosh_share_basket")},basketCriteria(){let e=new n(1,25);return e.addAssociation("salesChannel"),e.addAssociation("lineItems"),e.addSorting(n.sort("createdAt","DESC")),e},columns(){return[{property:"basketId",label:"frosh-share-basket.overview.columnBasketId",primary:!0},{property:"createdAt",label:"frosh-share-basket.overview.columnCreatedAt"},{property:"salesChannel.name",label:"frosh-share-basket.general.salesChannel"},{property:"saveCount",label:"frosh-share-basket.list.columnProductSaveCount"},{property:"lineItems",label:"frosh-share-basket.overview.columnLineItems",sortable:!1}]},dateFilter(){return g.getByName("date")}},created(){this.loadBaskets()},methods:{async loadBaskets(){this.isLoading=!0;try{this.baskets=await this.basketRepository.search(this.basketCriteria)}finally{this.isLoading=!1}}}});var{Module:_}=Shopware;_.register("frosh-share-basket",{type:"plugin",name:"ShareBasket",title:"frosh-share-basket.general.mainMenuItemGeneral",description:"frosh-share-basket.general.descriptionTextModule",color:"#079FDF",icon:"default-shopping-paper-bag-product",routes:{list:{component:"frosh-share-basket-list",path:"list",meta:{privilege:"frosh_share_basket.viewer"}},overview:{component:"frosh-share-basket-overview",path:"overview",meta:{privilege:"frosh_share_basket.viewer"}}},navigation:[{label:"frosh-share-basket.general.mainMenuItemGeneral",color:"#079FDF",path:"frosh.share.basket.list",icon:"default-shopping-paper-bag-product",parent:"sw-marketing",privilege:"frosh_share_basket.viewer"},{label:"frosh-share-basket.overview.title",color:"#079FDF",path:"frosh.share.basket.overview",icon:"default-shopping-paper-bag-product",parent:"sw-marketing",privilege:"frosh_share_basket.viewer"}]});})();
