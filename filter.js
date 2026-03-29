let filters = {
    search: '',
    topic: [],
    location: [],
    gender: [],
    range: [],
    page: 1
};

let $container = $('.speakers-filter-container');
let postsPerPage = $container.data('posts-per-page') || 16;
let showCount = $container.data('show-count');
let showHierarchy = $container.data('show-hierarchy');



function fetchData() {
    $.ajax({
        url: ajax_obj.ajaxurl,
        type: "POST",
        data: {
            action: "get_speakers",
            filters: filters,
            posts_per_page: postsPerPage,
            show_count: showCount,
            show_hierarchy: showHierarchy,
            selected_topics: JSON.stringify($container.data('selected-topics') || []),
            selected_locations: JSON.stringify($container.data('selected-locations') || []),
            selected_genders: JSON.stringify($container.data('selected-genders') || [])
        },
        success: function(res) {
            if (typeof res !== "object") return;
            
            // Update results
            $('.results').html(res.html || '');
            $('.pagination-wrapper').html(res.pagination || '');
            
            // Update all filters
            if (res.filters) {
                if (res.filters.topics) $('.topics-filter').html(res.filters.topics);
                if (res.filters.location) $('.location-filter').html(res.filters.location);
                if (res.filters.gender) $('.gender-filter').html(res.filters.gender);
            }
            
            // Re-initialize event handlers for dynamic content
            initializeFilterEvents();

            // let locationSlug = getLocationSlugFromURL();
            // if (locationSlug && filters.location.length === 0) {
            //     filters.location = [locationSlug];
            // }
            // //select auto checkbox
            // markSelectedFilters();
            
            // Update clear button state

            expandParentsOnSelection();
            expandParentsTopicOnSelection();
            updateClearButton();
        },
        error: function(xhr, status, error) {
            console.error('AJAX Error:', error);
        }
    });
}

// Initialize filter events
function initializeFilterEvents() {
    // Handle filter checkboxes (topics)
    $('.filter').off('change').on('change', function() {
        let type = $(this).data('type');
        let value = $(this).val();
        
        if (!filters[type]) filters[type] = [];
        
        if ($(this).is(':checked')) {
            if (!filters[type].includes(value)) filters[type].push(value);
        } else {
            filters[type] = filters[type].filter(item => item !== value);
        }
        
        filters.page = 1;
        fetchData();
    });
    
    // Handle filter checkboxes (locations and gender)
    $('.filter-cb').off('change').on('change', function() {
        let type = $(this).data('type');
        let value = $(this).val();
        
        if (!filters[type]) filters[type] = [];
        
        if ($(this).is(':checked')) {
            if (!filters[type].includes(value)) filters[type].push(value);
        } else {
            filters[type] = filters[type].filter(item => item !== value);
        }
        
        filters.page = 1;
        fetchData();
    });
}

// Update clear button state
function updateClearButton() {
    let hasFilters = filters.search !== '' || 
                    filters.topic.length > 0 || 
                    filters.location.length > 0 || 
                    filters.gender.length > 0;
    
    if (hasFilters) {
        $('.clear-filter').prop('disabled', false);
    } else {
        $('.clear-filter').prop('disabled', true);
    }
}

// Document ready
jQuery(document).ready(function($) {

    let locationSg = getLocationSlugFromURL();
    if (locationSg && filters.location.length === 0) {
        filters.location = [locationSg];
    }
    let TopicSlug = getTopicSlugFromURL();
    if (TopicSlug && filters.topic.length === 0) {
        filters.topic = [TopicSlug];
    }

    //console.log(locationSg);

    fetchData();
    markSelectedFilters();
    markTopicFilters();
});

// Search input
$(document).on('keyup', '.search', function() {
    filters.search = $(this).val();
    filters.page = 1;
    fetchData();
});

// Pagination
$(document).on('click', '.page-link', function(e) {
    e.preventDefault();
    let page = $(this).data('page');
    if (page) {
        filters.page = page;
        fetchData();
    }
});

// Clear all filters
$(document).on('click', '.clear-filter', function() {
    filters = {
        search: '',
        topic: [],
        location: [],
        gender: [],
        range: [],
        page: 1
    };
    
    $('.search').val('');
    $('input[type=checkbox].filter, input[type=checkbox].filter-cb').prop('checked', false);
    fetchData();
});

//checkbox auto checked
function markSelectedFilters() {
    if (filters.location.length > 0) {
        $('.filter[data-type="location"]').each(function() {
            if (filters.location.includes($(this).val())) {
                $(this).prop('checked', true);
            }
        });
    }
}
//checkbox auto checked
function markTopicFilters() {
    if (filters.topic.length > 0) {
        $('.filter[data-type="topic"]').each(function() {
            if (s.topic.includes($(this).val())) {
                $(this).prop('checked', true);
            }
        });
    }
}


// Filter toggle (optional - for mobile)
$(document).on('click', '.filter-toggle', function() {
    $('.custom-filter').toggleClass('active');
});



function getLocationSlugFromURL() {
    let path = window.location.pathname.toLowerCase().trim();

    let parts = path.split('/').filter(function(p) {
        return p !== '';
    });

    let locationIndex = parts.indexOf('location');

    if (locationIndex !== -1 && parts.length > locationIndex + 1) {
        return parts[locationIndex + 1];
    }

    return null;
}

//console.log('Slug:', getLocationSlugFromURL());

function getTopicSlugFromURL() {
    let path = window.location.pathname.toLowerCase().trim();

    let parts = path.split('/').filter(function(p) {
        return p !== '';
    });

    let locationIndex = parts.indexOf('topic');

    if (locationIndex !== -1 && parts.length > locationIndex + 1) {
        return parts[locationIndex + 1];
    }

    return null;
}

//console.log('Slug:', getTopicSlugFromURL());

function expandParentsOnSelection() {
    $('.card.level-0').each(function () {
        let $parent = $(this);

        // check ANY checked checkbox inside (child or self)
        let hasChecked = $parent.find('input.filter:checked').length > 0;

        let $collapse = $parent.find('> .collapse');
        let $toggleBtn = $parent.find('[data-toggle="collapse"]');

        if (hasChecked) {
            $collapse.addClass('show in').attr('aria-expanded', 'true');
            $toggleBtn.attr('aria-expanded', 'true');
        } else {
            $collapse.removeClass('show in').attr('aria-expanded', 'false');
            $toggleBtn.attr('aria-expanded', 'false');
        }
    });
}
function expandParentsTopicOnSelection() {
    $('.card').each(function () {
        let parentTopic = $(this);

        // check ANY checked checkbox inside (child or self)
        let hasChecked = parentTopic.find('input.filter:checked').length > 0;

        let collapse = parentTopic.find('> .collapse');
        let toggleBtn = parentTopic.find('[data-toggle="collapse"]');

        if (hasChecked) {
            collapse.addClass('show in').attr('aria-expanded', 'true');
            toggleBtn.attr('aria-expanded', 'true');
        } else {
            collapse.removeClass('show in').attr('aria-expanded', 'false');
            toggleBtn.attr('aria-expanded', 'false');
        }
    });
}
