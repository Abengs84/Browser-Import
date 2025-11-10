/* BOOKMARK IMPORTER JS FILE */
// Global variables for caching and loading state
var bookmarkImporterGroupsCache = null;
var bookmarkImporterGroupsLoading = false;
var bookmarkImporterCategoriesCache = null;
var bookmarkImporterCategoriesLoading = false;

bookmarkImporterLaunch();

function bookmarkImporterLaunch() {
	if (activeInfo.plugins["BOOKMARKIMPORTER-enabled"] == true) {
		console.log('[BookmarkImporter] Plugin enabled, setting up...');
		setupBookmarkImporter();
		
		// Try multiple ways to detect when settings modal/content is loaded
		// Method 1: Bootstrap modal event (any modal)
		$(document).on('shown.bs.modal', function(e) {
			var $modal = $(e.target);
			if ($modal.find('#BOOKMARKIMPORTER-settings-modal').length > 0 || $modal.is('#BOOKMARKIMPORTER-settings-modal')) {
				console.log('[BookmarkImporter] Modal shown event triggered');
				setTimeout(function() {
					loadBookmarkImporterCategories();
					// Only call loadAllGroups once - it handles both dropdowns
					loadAllGroups();
				}, 100);
			}
		});
		
		// Note: Cache clearing is handled in setupBookmarkImporter() hide.bs.modal handler
		
		// Method 2: When settings content is inserted
		$(document).on('DOMNodeInserted', function(e) {
			if ($(e.target).find('#bookmark-import-category').length > 0 || $(e.target).is('#bookmark-import-category')) {
				console.log('[BookmarkImporter] Settings content detected via DOMNodeInserted');
				setTimeout(function() {
					loadBookmarkImporterCategories();
					// Only call loadAllGroups once - it handles both dropdowns
					loadAllGroups();
				}, 200);
			}
		});
		
		// Method 3: Poll for element existence (fallback) - more aggressive
		let checkInterval = setInterval(function() {
			var $categorySelect = $('#bookmark-import-category');
			var $groupSelect = $('#bookmark-import-group');
			
			if ($categorySelect.length > 0 && $groupSelect.length > 0) {
				var categoryText = $categorySelect.html() || '';
				var groupText = $groupSelect.html() || '';
				
				// Check if they still show "Loading..." text or are empty
				if (categoryText.indexOf('Loading') !== -1 || groupText.indexOf('Loading') !== -1 || 
				    categoryText.trim() === '' || groupText.trim() === '' ||
				    categoryText.indexOf('Loading categories') !== -1 || groupText.indexOf('Loading groups') !== -1) {
					console.log('[BookmarkImporter] Settings elements found with "Loading" text, loading data');
					loadBookmarkImporterCategories();
					// Only call loadAllGroups once - it handles both dropdowns
					loadAllGroups();
					clearInterval(checkInterval);
				} else {
					// Elements exist but already have data, so we can stop checking
					clearInterval(checkInterval);
				}
			}
		}, 300);
		
		// Clear interval after 15 seconds
		setTimeout(function() {
			clearInterval(checkInterval);
		}, 15000);
		
		// Method 4: Also try when clicking on settings tab - wait for modal content to load
		$(document).on('click', 'a[href*="BOOKMARKIMPORTER"]', function() {
			console.log('[BookmarkImporter] Settings link clicked');
			// Wait for modal content to be loaded - check for longer
			var checkCount = 0;
			var checkInterval = setInterval(function() {
				checkCount++;
				var $categorySelect = $('#bookmark-import-category');
				var $groupSelect = $('#bookmark-import-group');
				
				if ($categorySelect.length > 0 && $groupSelect.length > 0) {
					console.log('[BookmarkImporter] Settings elements found after click, loading data');
					clearInterval(checkInterval);
					loadBookmarkImporterCategories();
					// Only call loadAllGroups once - it handles both dropdowns
					loadAllGroups();
				} else if (checkCount > 50) {
					// Stop checking after 5 seconds (50 * 100ms)
					clearInterval(checkInterval);
					console.warn('[BookmarkImporter] Settings elements not found after click, will rely on polling');
				}
			}, 100);
		});
	} else {
		console.warn('[BookmarkImporter] Plugin not enabled in activeInfo');
	}
}

function loadBookmarkImporterCategories(retryCount) {
	retryCount = retryCount || 0;
	console.log('[BookmarkImporter] loadBookmarkImporterCategories() called (attempt ' + (retryCount + 1) + ')');
	
	// Set loading flag IMMEDIATELY to prevent multiple simultaneous calls
	if (bookmarkImporterCategoriesLoading && retryCount === 0) {
		console.log('[BookmarkImporter] Categories already loading, skipping duplicate call');
		return;
	}
	
	let select = $('#bookmark-import-category');
	if (select.length === 0) {
		if (retryCount < 10) {
			console.warn('[BookmarkImporter] Category select element not found, will retry...');
			// Retry after a short delay
			setTimeout(function() {
				loadBookmarkImporterCategories(retryCount + 1);
			}, 200);
		} else {
			console.error('[BookmarkImporter] Category select element not found after 10 attempts');
		}
		return;
	}
	
	// Determine which type of categories to load based on "Import As" selection
	let importType = $('#bookmark-import-type').val() || 'bookmark';
	let apiEndpoint = importType === 'bookmark' 
		? 'api/v2/plugins/bookmarkimporter/categories'
		: 'api/v2/plugins/bookmarkimporter/regular-categories';
	
	// Set loading flag immediately (before setTimeout)
	bookmarkImporterCategoriesLoading = true;
	
	// Add a delay to avoid conflicts with other API calls (like buildGroupManagement)
	// This prevents the request from being aborted by $.xhrPool.abortAll
	// Use longer delay for first attempt to let Organizr's API pool finish and reset dropdowns
	let delay = retryCount > 0 ? 500 : 2000; // First attempt: 2000ms delay, retries: 500ms
	
	setTimeout(function() {
		// Double-check element still exists (modal might have closed)
		// Re-query to get fresh DOM state
		let select = $('#bookmark-import-category');
		if (select.length === 0) {
			bookmarkImporterCategoriesLoading = false;
			return;
		}
		
		// NOW check if categories are already loaded (after Organizr has had time to reset the dropdown)
		// This check happens AFTER the delay, so Organizr has had time to reset the dropdown
		// Re-query the options to get the current state
		if (retryCount === 0) {
			let currentOptions = select.find('option').length;
			let firstOption = select.find('option').first();
			let currentText = firstOption.length > 0 ? firstOption.text() : '';
			
			console.log('[BookmarkImporter] Checking categories dropdown (after delay) - options:', currentOptions, 'text:', currentText);
			
			// PRIORITY: Check for loading/error states first - if we see these, we MUST reload
			if (currentText === 'Loading categories...' || currentText === 'Error loading categories') {
				// If we have cache and dropdown shows "Loading...", use cache immediately
				if (bookmarkImporterCategoriesCache) {
					console.log('[BookmarkImporter] Dropdown shows loading state, using cached categories data');
					bookmarkImporterCategoriesLoading = false;
					populateCategoryDropdown(bookmarkImporterCategoriesCache);
					return;
				}
				console.log('[BookmarkImporter] Dropdown shows loading/error state, will reload');
				// Continue to load below
			} else if (currentOptions > 1 && currentText !== 'No categories available') {
				// Dropdown is populated - but if there's no cache, they might be stale from previous modal open
				// Only skip if we have a cache (meaning we loaded data in this modal session)
				if (bookmarkImporterCategoriesCache) {
					console.log('[BookmarkImporter] Categories already loaded (with cache), skipping');
					bookmarkImporterCategoriesLoading = false;
					return;
				}
				// No cache means modal was closed and reopened - dropdowns might be stale, so reload
				console.log('[BookmarkImporter] Categories dropdown shows populated values but no cache - modal was likely reopened, will reload to ensure fresh data');
			}
		}
		
		console.log('[BookmarkImporter] Making API call to load ' + importType + ' categories...');
		select.html('<option value="">Loading categories...</option>');
		
		organizrAPI2('GET', apiEndpoint).success(function(data) {
			bookmarkImporterCategoriesLoading = false;
			// Double-check element still exists (modal might have closed)
			let select = $('#bookmark-import-category');
			if (select.length === 0) {
				return;
			}
			
			console.log('[BookmarkImporter] Categories API response:', data);
			try {
				let response = data.response;
				select.html('<option value="">Use Default Category</option>');
				
				// Check for categories in response.data
				let categories = null;
				if (response.data) {
					if (Array.isArray(response.data)) {
						// Direct array
						categories = response.data;
					} else if (response.data.categories && Array.isArray(response.data.categories)) {
						// Object with 'categories' key
						categories = response.data.categories;
					}
				}
				
				// Cache the categories data
				bookmarkImporterCategoriesCache = categories;
				
				// Populate the dropdown
				populateCategoryDropdown(categories);
			} catch (e) {
				bookmarkImporterCategoriesLoading = false;
				console.error('[BookmarkImporter] Error loading categories:', e, data);
				let select = $('#bookmark-import-category');
				if (select.length > 0) {
					select.html('<option value="">Error loading categories</option>');
				}
				organizrCatchError(e, data);
			}
		}).fail(function(xhr) {
			// Check if request was aborted
			if (xhr.status === 0 || xhr.statusText === 'abort' || xhr.readyState === 0) {
				// Request was aborted, retry after a delay
				if (retryCount < 3) {
					console.warn('[BookmarkImporter] Categories request was aborted, retrying... (attempt ' + (retryCount + 1) + ')');
					// Reset loading flag before retry
					bookmarkImporterCategoriesLoading = false;
					setTimeout(function() {
						loadBookmarkImporterCategories(retryCount + 1);
					}, 1000);
				} else {
					bookmarkImporterCategoriesLoading = false;
					console.error('[BookmarkImporter] Failed to load categories after 3 retries due to aborted requests');
					let select = $('#bookmark-import-category');
					if (select.length > 0) {
						select.html('<option value="">Error loading categories (request aborted)</option>');
					}
				}
			} else {
				// Real error, not an abort
				bookmarkImporterCategoriesLoading = false;
				console.error('[BookmarkImporter] Failed to load categories:', xhr);
				let select = $('#bookmark-import-category');
				if (select.length > 0) {
					select.html('<option value="">Error loading categories</option>');
				}
				OrganizrApiError(xhr);
			}
		});
	}, delay);
}

// Note: bookmarkImporterGroupsLoading and bookmarkImporterGroupsCache are declared at the top of the file

// Shared function to load groups and populate both dropdowns
function loadAllGroups(retryCount) {
	retryCount = retryCount || 0;
	
	// Set loading flag IMMEDIATELY to prevent multiple simultaneous calls
	if (bookmarkImporterGroupsLoading && retryCount === 0) {
		console.log('[BookmarkImporter] Groups already loading, skipping duplicate call');
		return;
	}
	
	let bookmarkSelect = $('#bookmark-import-group');
	let tabGroupSelect = $('#tabgroup-import-group');
	
	// Set loading flag immediately (before setTimeout)
	bookmarkImporterGroupsLoading = true;
	
	// Add a significant delay to avoid conflicts with other API calls (like buildGroupManagement)
	// This prevents the request from being aborted by $.xhrPool.abortAll
	// Use longer delay for first attempt to let Organizr's API pool finish and reset dropdowns
	let delay = retryCount > 0 ? 1000 : 3000; // First attempt: 3000ms delay, retries: 1000ms
	
	setTimeout(function() {
		// Double-check elements still exist (modal might have closed)
		// Re-query to get fresh DOM state
		let bookmarkSelect = $('#bookmark-import-group');
		let tabGroupSelect = $('#tabgroup-import-group');
		
		if (bookmarkSelect.length === 0 && tabGroupSelect.length === 0) {
			bookmarkImporterGroupsLoading = false;
			return;
		}
		
		// NOW check if both dropdowns are already populated (after Organizr has had time to reset them)
		// This check happens AFTER the delay, so Organizr has had time to reset the dropdowns
		// Re-query the options to get the current state
		if (retryCount === 0 && bookmarkSelect.length > 0 && tabGroupSelect.length > 0) {
			// First check option count - if only 1 option, it's likely "Loading groups..."
			let bookmarkOptions = bookmarkSelect.find('option').length;
			let tabGroupOptions = tabGroupSelect.find('option').length;
			
			// Get the first option text (most reliable indicator of current state)
			let bookmarkFirstOption = bookmarkSelect.find('option').first();
			let tabGroupFirstOption = tabGroupSelect.find('option').first();
			
			let bookmarkFirstText = bookmarkFirstOption.length > 0 ? bookmarkFirstOption.text() : '';
			let tabGroupFirstText = tabGroupFirstOption.length > 0 ? tabGroupFirstOption.text() : '';
			
			console.log('[BookmarkImporter] Checking dropdowns (after delay) - bookmark:', bookmarkOptions, 'options, first text:', bookmarkFirstText);
			console.log('[BookmarkImporter] Checking dropdowns (after delay) - tabGroup:', tabGroupOptions, 'options, first text:', tabGroupFirstText);
			
			// PRIORITY: Check for loading/error states first - if we see these, we MUST reload
			if (bookmarkOptions === 1 || tabGroupOptions === 1 ||
			    bookmarkFirstText === 'Loading groups...' || tabGroupFirstText === 'Loading groups...' ||
			    bookmarkFirstText === 'Error loading groups' || tabGroupFirstText === 'Error loading groups') {
				// If we have cache and dropdowns show "Loading...", use cache immediately
				if (bookmarkImporterGroupsCache) {
					console.log('[BookmarkImporter] Dropdowns reset to loading state, using cached groups data');
					bookmarkImporterGroupsLoading = false;
					populateGroupDropdowns(bookmarkImporterGroupsCache);
					return;
				}
				// No cache, proceed to load fresh data
				console.log('[BookmarkImporter] Dropdowns show loading/error state, will reload');
			} else if (bookmarkOptions > 1 && tabGroupOptions > 1) {
				// Dropdowns are populated - but if there's no cache, they might be stale from previous modal open
				// Only skip if we have a cache (meaning we loaded data in this modal session)
				if (bookmarkImporterGroupsCache) {
					console.log('[BookmarkImporter] Groups already loaded in both dropdowns (with cache), skipping');
					bookmarkImporterGroupsLoading = false;
					return;
				}
				// No cache means modal was closed and reopened - dropdowns might be stale, so reload
				console.log('[BookmarkImporter] Dropdowns show populated values but no cache - modal was likely reopened, will reload to ensure fresh data');
			}
		}
		
		// Loading flag already set at line 259, no need to set again
		// Update both dropdowns to show loading
		if (bookmarkSelect.length > 0) {
			bookmarkSelect.html('<option value="">Loading groups...</option>');
		}
		if (tabGroupSelect.length > 0) {
			tabGroupSelect.html('<option value="">Loading groups...</option>');
		}
		
		console.log('[BookmarkImporter] Making API call to load groups...');
		
		organizrAPI2('GET', 'api/v2/groups').success(function(data) {
			bookmarkImporterGroupsLoading = false;
			
			// Double-check elements still exist (modal might have closed)
			let bookmarkSelect = $('#bookmark-import-group');
			let tabGroupSelect = $('#tabgroup-import-group');
			
			if (bookmarkSelect.length === 0 && tabGroupSelect.length === 0) {
				return;
			}
			
			console.log('[BookmarkImporter] Groups API response:', data);
			try {
				let response = data.response;
				
				// Parse groups from response
				let groups = null;
				if (response.data) {
					if (Array.isArray(response.data)) {
						groups = response.data;
					} else if (response.data.groups && Array.isArray(response.data.groups)) {
						groups = response.data.groups;
					}
				}
				
				// Cache the groups data
				bookmarkImporterGroupsCache = groups;
				
				console.log('[BookmarkImporter] Parsed groups:', groups ? groups.length : 0, 'groups');
				
				// Populate both dropdowns
				populateGroupDropdowns(groups);
			} catch (e) {
				bookmarkImporterGroupsLoading = false;
				console.error('[BookmarkImporter] Error loading groups:', e, data);
				let bookmarkSelect = $('#bookmark-import-group');
				let tabGroupSelect = $('#tabgroup-import-group');
				if (bookmarkSelect.length > 0) {
					bookmarkSelect.html('<option value="">Error loading groups</option>');
				}
				if (tabGroupSelect.length > 0) {
					tabGroupSelect.html('<option value="">Error loading groups</option>');
				}
				organizrCatchError(e, data);
			}
		}).fail(function(xhr) {
			bookmarkImporterGroupsLoading = false;
			
			// Check if request was aborted (status 0 or statusText 'abort')
			if (xhr.status === 0 || xhr.statusText === 'abort' || xhr.readyState === 0) {
				// Request was aborted, retry after a longer delay
				if (retryCount < 2) {
					console.warn('[BookmarkImporter] Groups request was aborted, retrying... (attempt ' + (retryCount + 1) + ')');
					// Reset loading flag before retry
					bookmarkImporterGroupsLoading = false;
					setTimeout(function() {
						loadAllGroups(retryCount + 1);
					}, 2000);
				} else {
					console.error('[BookmarkImporter] Failed to load groups after 3 retries due to aborted requests');
					let bookmarkSelect = $('#bookmark-import-group');
					let tabGroupSelect = $('#tabgroup-import-group');
					if (bookmarkSelect.length > 0) {
						bookmarkSelect.html('<option value="">Error loading groups (request aborted)</option>');
					}
					if (tabGroupSelect.length > 0) {
						tabGroupSelect.html('<option value="">Error loading groups (request aborted)</option>');
					}
				}
			} else {
				// Real error, not an abort
				console.error('[BookmarkImporter] Failed to load groups:', xhr);
				let bookmarkSelect = $('#bookmark-import-group');
				let tabGroupSelect = $('#tabgroup-import-group');
				if (bookmarkSelect.length > 0) {
					bookmarkSelect.html('<option value="">Error loading groups</option>');
				}
				if (tabGroupSelect.length > 0) {
					tabGroupSelect.html('<option value="">Error loading groups</option>');
				}
				OrganizrApiError(xhr);
			}
		});
	}, delay);
}

// Helper function to populate category dropdown
function populateCategoryDropdown(categories) {
	console.log('[BookmarkImporter] populateCategoryDropdown called with', categories ? categories.length : 0, 'categories');
	let select = $('#bookmark-import-category');
	
	if (categories && categories.length > 0) {
		// Build options HTML
		let optionsHtml = '<option value="">Use Default Category</option>';
		$.each(categories, function(i, category) {
			if (category && category.category_id && category.category) {
				optionsHtml += '<option value="' + category.category_id + '">' + category.category + '</option>';
			}
		});
		
		if (select.length > 0) {
			select.html(optionsHtml);
			console.log('[BookmarkImporter] Populated category dropdown with', select.find('option').length, 'options');
		}
	} else {
		console.warn('[BookmarkImporter] No categories found in response');
		if (select.length > 0) {
			select.html('<option value="">No categories available</option>');
		}
	}
}

// Helper function to populate both group dropdowns
function populateGroupDropdowns(groups) {
	console.log('[BookmarkImporter] populateGroupDropdowns called with', groups ? groups.length : 0, 'groups');
	let bookmarkSelect = $('#bookmark-import-group');
	let tabGroupSelect = $('#tabgroup-import-group');
	
	console.log('[BookmarkImporter] Found dropdowns - bookmark:', bookmarkSelect.length, 'tabGroup:', tabGroupSelect.length);
	
	if (groups && groups.length > 0) {
		// Build options HTML
		let optionsHtml = '<option value="">Use Default Group</option>';
		$.each(groups, function(i, group) {
			if (group && group.group_id && group.group) {
				optionsHtml += '<option value="' + group.group_id + '">' + group.group + '</option>';
			}
		});
		
		// Populate bookmark import dropdown
		if (bookmarkSelect.length > 0) {
			bookmarkSelect.html(optionsHtml);
			console.log('[BookmarkImporter] Populated bookmark dropdown with', bookmarkSelect.find('option').length, 'options');
		}
		
		// Populate tab group import dropdown
		if (tabGroupSelect.length > 0) {
			tabGroupSelect.html(optionsHtml);
			console.log('[BookmarkImporter] Populated tabGroup dropdown with', tabGroupSelect.find('option').length, 'options');
		}
	} else {
		console.warn('[BookmarkImporter] No groups found in response');
		let noGroupsHtml = '<option value="">No groups available</option>';
		if (bookmarkSelect.length > 0) {
			bookmarkSelect.html(noGroupsHtml);
		}
		if (tabGroupSelect.length > 0) {
			tabGroupSelect.html(noGroupsHtml);
		}
	}
}

// Wrapper function for backward compatibility
function loadBookmarkImporterGroups(retryCount) {
	loadAllGroups(retryCount);
}

function setupBookmarkImporter() {
	// Helper function to find the modal element
	function getModal() {
		var $modal = $('#BOOKMARKIMPORTER-settings-modal').closest('.modal');
		if ($modal.length === 0) {
			$modal = $('.modal:has(#BOOKMARKIMPORTER-settings-modal)');
		}
		return $modal;
	}
	
	// Helper function to clear dirty state
	function clearDirtyState($modal) {
		if (!$modal || $modal.length === 0) {
			$modal = getModal();
		}
		if ($modal.length > 0) {
			$modal.removeAttr('data-dirty');
			$modal.find('form').removeAttr('data-dirty');
			$modal.find('input, select').removeAttr('data-dirty');
			$modal.find('input, select').removeAttr('data-changed');
		}
		$('body').removeAttr('data-dirty');
		$(document).removeAttr('data-dirty');
	}
	
	// Hide save button - multiple methods to catch it
	function hideSaveButton() {
		// Hide the specific save button by ID and add hidden class (rubberBand class triggers the notification)
		$('#BOOKMARKIMPORTER-settings-page-save').hide().addClass('hidden');
		
		// Find the modal that contains our settings
		var $modal = getModal();
		
		// Hide save button in modal footer - try multiple selectors
		$modal.find('.modal-footer button[type="submit"]').not('#bookmark-import-button, #tabgroup-import-button').hide().addClass('hidden');
		$modal.find('.modal-footer .btn-primary').not('#bookmark-import-button, #tabgroup-import-button').hide().addClass('hidden');
		$modal.find('.modal-footer .btn-success').not('#bookmark-import-button, #tabgroup-import-button').hide().addClass('hidden');
		$modal.find('.modal-header button[type="submit"]').not('#bookmark-import-button, #tabgroup-import-button').hide().addClass('hidden');
		$modal.find('.modal-header .btn-primary').not('#bookmark-import-button, #tabgroup-import-button').hide().addClass('hidden');
		
		// Hide all rubberBand elements (these trigger the "forgot to save" notification)
		$modal.find('.rubberBand').addClass('hidden').hide();
		
		// Also check for save buttons anywhere in the modal
		$modal.find('button[type="submit"]').not('#bookmark-import-button, #tabgroup-import-button').each(function() {
			var $btn = $(this);
			// Hide if it's a save/submit button (check text content)
			var btnText = $btn.text().toLowerCase().trim();
			if (btnText === 'save' || btnText === 'submit' || $btn.hasClass('btn-primary') || $btn.hasClass('btn-success')) {
				$btn.hide().addClass('hidden');
			}
		});
		
		// Also hide by ID anywhere in the document
		$('#BOOKMARKIMPORTER-settings-page-save').hide().addClass('hidden');
	}
	
	// Hide save button when modal is shown
	$(document).on('shown.bs.modal', function(e) {
		if ($(e.target).find('#BOOKMARKIMPORTER-settings-modal').length > 0 || $(e.target).is('#BOOKMARKIMPORTER-settings-modal')) {
			hideSaveButton();
			
			// Prevent form change tracking
			var $modal = $(e.target);
			clearDirtyState($modal);
			
			// Set initial Tab Type visibility based on current Import As selection
			setTimeout(function() {
				toggleTabTypeVisibility();
			}, 100);
			
			// Remove addFormTick class to prevent Organizr from tracking changes
			$modal.find('#bookmark-import-category, #bookmark-import-group, #bookmark-import-file, #bookmark-import-type, #bookmark-import-tabtype, #tabgroup-import-file, #tabgroup-select, #tabgroup-import-type, #tabgroup-import-group, #tabgroup-import-tabtype').removeClass('addFormTick');
			
			// Stop change events from being tracked
			$modal.find('input, select').off('change.addFormTick').off('keydown.addFormTick');
			$modal.find('input, select').on('change', function(e) {
				// Don't track changes for our plugin inputs
				clearDirtyState($modal);
				e.stopPropagation();
			});
		}
	});
	
	// Clear dirty state when modal is hidden - do this BEFORE the modal closes
	$(document).on('hide.bs.modal', function(e) {
		if ($(e.target).find('#BOOKMARKIMPORTER-settings-modal').length > 0 || $(e.target).is('#BOOKMARKIMPORTER-settings-modal')) {
			var $modal = $(e.target);
			
			// Hide the save button with rubberBand class to prevent "forgot to save" notification
			$modal.find('.rubberBand').addClass('hidden');
			$('#BOOKMARKIMPORTER-settings-page-save').addClass('hidden');
			
			// Clear all dirty state immediately
			clearDirtyState($modal);
			$modal.find('input, select').removeClass('has-success');
			
			// Clear any form tracking
			if (typeof resetFormDirty === 'function') {
				resetFormDirty();
			}
			
			// Clear groups and categories cache and reset loading flags when modal closes
			// This ensures fresh data is loaded when modal reopens
			bookmarkImporterGroupsCache = null;
			bookmarkImporterGroupsLoading = false;
			bookmarkImporterCategoriesCache = null;
			bookmarkImporterCategoriesLoading = false;
			console.log('[BookmarkImporter] Modal closing - cleared groups and categories cache');
		}
	});
	
	// Also clear when modal is fully hidden
	$(document).on('hidden.bs.modal', function(e) {
		if ($(e.target).find('#BOOKMARKIMPORTER-settings-modal').length > 0 || $(e.target).is('#BOOKMARKIMPORTER-settings-modal')) {
			// Hide any "forgot to save" notifications that might have appeared
			$('.iziToast.warning-notify').each(function() {
				var $toast = $(this);
				var message = $toast.find('.iziToast-title').text();
				if (message && message.indexOf('forgot to save') !== -1) {
					$toast.fadeOut(200, function() {
						$(this).remove();
					});
				}
			});
		}
	});
	
	// Hide save button when DOM changes
	$(document).on('DOMNodeInserted', function(e) {
		if ($(e.target).find('#BOOKMARKIMPORTER-settings-modal').length || $(e.target).is('#BOOKMARKIMPORTER-settings-modal')) {
			setTimeout(hideSaveButton, 100);
		}
	});
	
	// Hide save button when file input changes (after file upload)
	$(document).on('change', '#bookmark-import-file', function() {
		setTimeout(hideSaveButton, 200);
		setTimeout(hideSaveButton, 500);
		setTimeout(hideSaveButton, 1000);
	});
	
	// Hide save button when tab group file input changes (after file upload)
	$(document).on('change', '#tabgroup-import-file', function() {
		setTimeout(hideSaveButton, 200);
		setTimeout(hideSaveButton, 500);
		setTimeout(hideSaveButton, 1000);
		
		// Clear dirty state
		clearDirtyState();
		$(this).removeAttr('data-changed');
	});
	
	// Function to toggle Tab Type visibility based on Import As selection
	function toggleTabTypeVisibility() {
		var importType = $('#bookmark-import-type').val();
		var $tabTypeGroup = $('#bookmark-import-tabtype-group');
		
		// Show Tab Type only when importing as "regular" tabs
		// Hide when importing as "bookmark" tabs
		if (importType === 'regular') {
			$tabTypeGroup.slideDown(200);
		} else {
			$tabTypeGroup.slideUp(200);
		}
	}
	
	// Show/hide new category input
	$(document).on('click', '#bookmark-import-create-category', function() {
		$('#bookmark-import-new-category-input').slideDown(200);
		$('#bookmark-import-new-category-name').focus();
		hideSaveButton();
		clearDirtyState();
	});
	
	$(document).on('click', '#bookmark-import-create-category-cancel', function() {
		$('#bookmark-import-new-category-input').slideUp(200);
		$('#bookmark-import-new-category-name').val('');
		hideSaveButton();
		clearDirtyState();
	});
	
	// Create new category
	$(document).on('click', '#bookmark-import-create-category-confirm', function() {
		var categoryName = $('#bookmark-import-new-category-name').val().trim();
		
		if (!categoryName) {
			message('Error', 'Please enter a category name', activeInfo.settings.notifications.position, '#FFF', 'error', '3000');
			$('#bookmark-import-new-category-name').focus();
			return;
		}
		
		if (categoryName.length > 50) {
			message('Error', 'Category name must be 50 characters or less', activeInfo.settings.notifications.position, '#FFF', 'error', '3000');
			$('#bookmark-import-new-category-name').focus();
			return;
		}
		
		// Determine which API endpoint to use based on "Import As" selection
		var importType = $('#bookmark-import-type').val() || 'bookmark';
		var apiEndpoint = importType === 'bookmark' 
			? 'api/v2/plugins/bookmark/categories'
			: 'api/v2/categories';
		
		var $btn = $(this);
		var originalHtml = $btn.html();
		$btn.prop('disabled', true).html('<i class="fa fa-spin fa-refresh"></i> Creating...');
		
		var categoryData = {
			category: categoryName
		};
		
		// Regular categories require an image field
		if (importType === 'regular') {
			categoryData.image = 'fontawesome::folder'; // Default icon for new categories
		}
		
		console.log('[BookmarkImporter] Creating new ' + importType + ' category:', categoryName);
		addDebugLog('Creating new ' + importType + ' category: ' + categoryName);
		
		organizrAPI2('POST', apiEndpoint, categoryData, true).success(function(data) {
			console.log('[BookmarkImporter] Category creation response:', data);
			addDebugLog('Category creation response: ' + JSON.stringify(data, null, 2));
			
			if (data.response && data.response.result === 'success') {
				message('Success', 'Category "' + categoryName + '" created successfully', activeInfo.settings.notifications.position, '#FFF', 'success', '3000');
				
				// Hide the input field
				$('#bookmark-import-new-category-input').slideUp(200);
				$('#bookmark-import-new-category-name').val('');
				
				// Get the newly created category ID from response if available
				var newCategoryId = null;
				if (data.response.data && data.response.data.category_id) {
					newCategoryId = data.response.data.category_id;
				} else if (data.response.data && Array.isArray(data.response.data) && data.response.data.length > 0) {
					// Sometimes the response is an array
					var newCategory = data.response.data.find(function(cat) {
						return cat.category === categoryName;
					});
					if (newCategory && newCategory.category_id) {
						newCategoryId = newCategory.category_id;
					}
				}
				
				// Clear categories cache to force a fresh reload with the new category
				bookmarkImporterCategoriesCache = null;
				bookmarkImporterCategoriesLoading = false;
				
				// Reload categories and select the newly created one
				loadBookmarkImporterCategories(0);
				
				// Wait for categories to load, then select the new one
				var selectAttempts = 0;
				var selectInterval = setInterval(function() {
					selectAttempts++;
					var select = $('#bookmark-import-category');
					
					// Check if categories have loaded (more than just "Use Default Category")
					if (select.find('option').length > 1) {
						clearInterval(selectInterval);
						
						// Try to select by ID first, then by name
						if (newCategoryId) {
							if (select.find('option[value="' + newCategoryId + '"]').length > 0) {
								select.val(newCategoryId);
								console.log('[BookmarkImporter] Selected newly created category by ID:', newCategoryId);
							} else {
								// Fallback to name matching
								select.find('option').each(function() {
									if ($(this).text() === categoryName) {
										select.val($(this).val());
										console.log('[BookmarkImporter] Selected newly created category by name:', categoryName);
										return false; // break
									}
								});
							}
						} else {
							// No ID available, match by name
							select.find('option').each(function() {
								if ($(this).text() === categoryName) {
									select.val($(this).val());
									console.log('[BookmarkImporter] Selected newly created category by name:', categoryName);
									return false; // break
								}
							});
						}
					} else if (selectAttempts > 20) {
						// Timeout after 2 seconds (20 * 100ms)
						clearInterval(selectInterval);
						console.warn('[BookmarkImporter] Timeout waiting for categories to load');
					}
				}, 100);
				
				hideSaveButton();
				clearDirtyState();
			} else {
				var errorMsg = data.response && data.response.message ? data.response.message : 'Failed to create category';
				message('Error', errorMsg, activeInfo.settings.notifications.position, '#FFF', 'error', '5000');
			}
		}).fail(function(xhr) {
			console.error('[BookmarkImporter] Category creation failed:', xhr);
			addDebugLog('ERROR: Category creation failed - ' + JSON.stringify({
				status: xhr.status,
				statusText: xhr.statusText,
				responseText: xhr.responseText
			}, null, 2));
			
			var errorMsg = 'Failed to create category';
			if (xhr.responseJSON && xhr.responseJSON.response && xhr.responseJSON.response.message) {
				errorMsg = xhr.responseJSON.response.message;
			}
			message('Error', errorMsg, activeInfo.settings.notifications.position, '#FFF', 'error', '5000');
		}).always(function() {
			$btn.prop('disabled', false).html(originalHtml);
		});
	});
	
	// Allow Enter key to create category
	$(document).on('keypress', '#bookmark-import-new-category-name', function(e) {
		if (e.which === 13) { // Enter key
			e.preventDefault();
			$('#bookmark-import-create-category-confirm').click();
		}
	});
	
	// Reload categories when "Import As" changes
	$(document).on('change', '#bookmark-import-type', function() {
		// Clear categories cache since we're switching between bookmark and regular categories
		bookmarkImporterCategoriesCache = null;
		bookmarkImporterCategoriesLoading = false;
		
		loadBookmarkImporterCategories();
		hideSaveButton();
		
		// Hide new category input if visible
		$('#bookmark-import-new-category-input').slideUp(200);
		$('#bookmark-import-new-category-name').val('');
		
		// Toggle Tab Type visibility
		toggleTabTypeVisibility();
		
		// Clear dirty state
		clearDirtyState();
		$(this).removeAttr('data-changed');
	});
	
	// Hide save button when dropdowns are clicked or changed
	$(document).on('click change focus', '#bookmark-import-category, #bookmark-import-group, #bookmark-import-type, #bookmark-import-tabtype', function() {
		setTimeout(hideSaveButton, 100);
		setTimeout(hideSaveButton, 300);
		setTimeout(hideSaveButton, 600);
		
		// Clear dirty state
		clearDirtyState();
	});
	
	// Hide save button when tab group dropdowns are clicked or changed
	$(document).on('click change focus', '#tabgroup-select, #tabgroup-import-type, #tabgroup-import-group, #tabgroup-import-tabtype', function() {
		setTimeout(hideSaveButton, 100);
		setTimeout(hideSaveButton, 300);
		setTimeout(hideSaveButton, 600);
		
		// Clear dirty state
		clearDirtyState();
		$(this).removeAttr('data-changed');
	});
	
	// Hide save button when any input in the modal is interacted with
	$(document).on('click change focus', '#BOOKMARKIMPORTER-settings-modal input, #BOOKMARKIMPORTER-settings-modal select', function() {
		setTimeout(hideSaveButton, 100);
		setTimeout(hideSaveButton, 300);
		
		// Clear dirty state
		clearDirtyState();
	});
	
	// Periodically check and hide save button (fallback)
	setInterval(function() {
		if ($('#BOOKMARKIMPORTER-settings-modal').is(':visible') || $('.modal:has(#BOOKMARKIMPORTER-settings-modal)').is(':visible')) {
			hideSaveButton();
			
			// Also clear dirty state periodically
			clearDirtyState();
		}
	}, 300);
	
	// Prevent beforeunload warning
	$(window).on('beforeunload', function(e) {
		var $modal = getModal();
		if ($modal.length > 0 && $modal.is(':visible')) {
			// Clear dirty state before page unload
			clearDirtyState($modal);
		}
	});
	
	// Add debug toggle button
	$('body').on('click', '#bookmark-import-debug-toggle', function() {
		$('#bookmark-import-debug').toggle();
	});
	
	// Clear all bookmarks button
	$('body').on('click', '#bookmark-clear-button', function() {
		var $btn = $(this);
		var $warning = $('#bookmark-clear-warning');
		
		// Show warning on first click
		if (!$warning.is(':visible')) {
			$warning.slideDown();
			$btn.html('<i class="fa fa-exclamation-triangle"></i> Click again to confirm');
			$btn.removeClass('btn-danger').addClass('btn-warning');
			return;
		}
		
		// Second click - confirm and clear
		if (!confirm('Are you sure you want to delete ALL bookmarks? This action cannot be undone!')) {
			$warning.slideUp();
			$btn.html('<i class="fa fa-trash"></i> Clear All Bookmarks');
			$btn.removeClass('btn-warning').addClass('btn-danger');
			return;
		}
		
		$btn.prop('disabled', true).html('<i class="fa fa-spin fa-refresh"></i> Clearing...');
		addDebugLog('Clearing all bookmarks...');
		
		organizrAPI2('DELETE', 'api/v2/plugins/bookmarkimporter/clear', null, true).done(function(data) {
			console.log('[BookmarkImporter] Clear response:', data);
			addDebugLog('Clear response: ' + JSON.stringify(data, null, 2));
			
			if (data.response && data.response.result === 'success') {
				message('Success', 'All bookmarks have been cleared', activeInfo.settings.notifications.position, '#FFF', 'success', '5000');
				$('#bookmark-import-results').html('<div class="alert alert-info" lang="en">All bookmarks have been cleared. You can now import bookmarks again.</div>').removeClass('hidden');
			} else {
				message('Error', data.response && data.response.message ? data.response.message : 'Failed to clear bookmarks', activeInfo.settings.notifications.position, '#FFF', 'error', '5000');
			}
		}).fail(function(xhr) {
			console.error('[BookmarkImporter] Clear failed:', xhr);
			addDebugLog('Clear failed: ' + JSON.stringify(xhr, null, 2));
			OrganizrApiError(xhr);
		}).always(function() {
			$btn.prop('disabled', false).html('<i class="fa fa-trash"></i> Clear All Bookmarks');
			$btn.removeClass('btn-warning').addClass('btn-danger');
			$warning.slideUp();
		});
	});
	
	$(document).on('click', '#bookmark-import-button', function() {
		console.log('[BookmarkImporter] Import button clicked');
		addDebugLog('Import button clicked');
		
		let fileInput = $('#bookmark-import-file')[0];
		
		if (!fileInput.files || fileInput.files.length === 0) {
			console.warn('[BookmarkImporter] No file selected');
			addDebugLog('ERROR: No file selected');
			message('Import Error', 'Please select a bookmark file to import', activeInfo.settings.notifications.position, '#FFF', 'warning', '5000');
			return;
		}
		
		let file = fileInput.files[0];
		let fileName = file.name.toLowerCase();
		let fileType = 'auto';
		
		console.log('[BookmarkImporter] File selected:', fileName, 'Size:', file.size, 'bytes');
		addDebugLog('File selected: ' + fileName + ' (' + file.size + ' bytes)');
		
		// Detect file type
		if (fileName.endsWith('.html')) {
			if (fileName.includes('chrome') || fileName.includes('bookmarks')) {
				fileType = 'chrome';
			} else {
				fileType = 'edge';
			}
		} else if (fileName.endsWith('.json')) {
			fileType = 'firefox';
		}
		
		console.log('[BookmarkImporter] Detected file type:', fileType);
		addDebugLog('Detected file type: ' + fileType);
		
		let reader = new FileReader();
		reader.onload = function(e) {
			let fileContent = e.target.result;
			let categoryId = $('#bookmark-import-category').val();
			let groupId = $('#bookmark-import-group').val();
			let importType = $('#bookmark-import-type').val() || 'bookmark';
			let tabType = parseInt($('#bookmark-import-tabtype').val()) || 1; // Default to iFrame (1)
			
			// Convert empty string to null
			if (categoryId === '') categoryId = null;
			if (groupId === '') groupId = null;
			
			console.log('[BookmarkImporter] File read successfully. Content length:', fileContent.length);
			console.log('[BookmarkImporter] Category ID:', categoryId, 'Group ID:', groupId, 'Import Type:', importType, 'Tab Type:', tabType);
			addDebugLog('File read successfully. Content length: ' + fileContent.length);
			addDebugLog('Category ID: ' + (categoryId || 'default') + ', Group ID: ' + (groupId || 'default') + ', Import Type: ' + importType + ', Tab Type: ' + tabType);
			
			// Show progress
			$('#bookmark-import-progress').removeClass('hidden');
			$('#bookmark-import-results').addClass('hidden');
			$('#bookmark-import-status').text('Processing bookmarks...');
			$('.progress-bar').css('width', '30%').text('30%');
			
			// Send to API
			let importData = {
				fileContent: fileContent,
				fileType: fileType,
				categoryId: categoryId,
				groupId: groupId,
				importType: importType,
				tabType: tabType
			};
			
			console.log('[BookmarkImporter] Sending import request to API...');
			addDebugLog('Sending import request to API...');
			
			$('.progress-bar').css('width', '60%').text('60%');
			$('#bookmark-import-status').text('Importing bookmarks...');
			
			organizrAPI2('POST', 'api/v2/plugins/bookmarkimporter/import', importData, true).success(function(data) {
				console.log('[BookmarkImporter] API response received:', data);
				addDebugLog('API response received: ' + JSON.stringify(data, null, 2));
				try {
					let response = data.response;
					$('.progress-bar').css('width', '100%').text('100%');
					$('#bookmark-import-status').text('Import complete!');
					
					let resultHtml = '<div class="alert alert-success">';
					resultHtml += '<h4>Import Results</h4>';
					resultHtml += '<p><strong>Total bookmarks:</strong> ' + response.data.total + '</p>';
					resultHtml += '<p><strong>Imported:</strong> ' + response.data.imported + '</p>';
					resultHtml += '<p><strong>Skipped (duplicates):</strong> ' + response.data.skipped + '</p>';
					
					if (response.data.errors && response.data.errors.length > 0) {
						resultHtml += '<p><strong>Errors:</strong> ' + response.data.errors.length + '</p>';
						resultHtml += '<ul>';
						$.each(response.data.errors, function(i, error) {
							resultHtml += '<li>' + error + '</li>';
						});
						resultHtml += '</ul>';
					}
					
					resultHtml += '</div>';
					
					$('#bookmark-import-results').html(resultHtml).removeClass('hidden');
					
					message('Import Complete', response.message, activeInfo.settings.notifications.position, '#FFF', 'success', '5000');
					
					// Reset file input
					$('#bookmark-import-file').val('');
					
					// Reload bookmark tabs if on that page
					if (typeof buildBookmarkTabEditor === 'function') {
						setTimeout(function() {
							buildBookmarkTabEditor();
						}, 1000);
					}
				} catch (e) {
					organizrCatchError(e, data);
					$('#bookmark-import-progress').addClass('hidden');
				}
			}).fail(function(xhr) {
				console.error('[BookmarkImporter] API request failed:', xhr);
				addDebugLog('ERROR: API request failed - ' + JSON.stringify({
					status: xhr.status,
					statusText: xhr.statusText,
					responseText: xhr.responseText
				}, null, 2));
				OrganizrApiError(xhr, 'Import Error');
				$('#bookmark-import-progress').addClass('hidden');
				$('#bookmark-import-status').text('Import failed. Please check the error message.');
			});
		};
		
		reader.onerror = function(error) {
			console.error('[BookmarkImporter] File read error:', error);
			addDebugLog('ERROR: Failed to read file - ' + JSON.stringify(error, null, 2));
			message('File Error', 'Failed to read the bookmark file', activeInfo.settings.notifications.position, '#FFF', 'error', '5000');
		};
		
		reader.readAsText(file);
	});
	
	// Tab Group Import functionality
	let tabGroupData = null;
	
	// Don't load groups immediately - wait for modal to be shown
	// Groups will be loaded when modal opens via the event handlers
	
	// Handle tab group file upload
	$(document).on('change', '#tabgroup-import-file', function() {
		let fileInput = $('#tabgroup-import-file')[0];
		
		if (!fileInput.files || fileInput.files.length === 0) {
			$('#tabgroup-select').html('<option value="">Please upload a JSON file first</option>').prop('disabled', true);
			$('#tabgroup-import-button').prop('disabled', true);
			tabGroupData = null;
			return;
		}
		
		let file = fileInput.files[0];
		let fileName = file.name.toLowerCase();
		
		if (!fileName.endsWith('.json')) {
			message('File Error', 'Please select a JSON file', activeInfo.settings.notifications.position, '#FFF', 'error', '5000');
			$('#tabgroup-select').html('<option value="">Please upload a JSON file first</option>').prop('disabled', true);
			$('#tabgroup-import-button').prop('disabled', true);
			tabGroupData = null;
			return;
		}
		
		let reader = new FileReader();
		reader.onload = function(e) {
			try {
				let fileContent = e.target.result;
				let jsonData = JSON.parse(fileContent);
				
				// Parse tab groups from various formats
				let tabGroups = parseTabGroupJSON(jsonData);
				
				if (tabGroups.length === 0) {
					message('Parse Error', 'No tab groups found in the JSON file. Please ensure the file is from a supported extension.', activeInfo.settings.notifications.position, '#FFF', 'error', '5000');
					$('#tabgroup-select').html('<option value="">No tab groups found</option>').prop('disabled', true);
					$('#tabgroup-import-button').prop('disabled', true);
					tabGroupData = null;
					return;
				}
				
				// Store the parsed data
				tabGroupData = {
					raw: jsonData,
					groups: tabGroups
				};
				
				// Populate the select dropdown
				let selectHtml = '<option value="">Select a tab group to import...</option>';
				$.each(tabGroups, function(i, group) {
					let tabCount = group.tabs ? group.tabs.length : 0;
					selectHtml += '<option value="' + i + '">' + group.name + ' (' + tabCount + ' tabs)</option>';
				});
				
				$('#tabgroup-select').html(selectHtml).prop('disabled', false);
				$('#tabgroup-import-button').prop('disabled', false);
				
				// Clear dirty state after file processing
				clearDirtyState();
				$('#tabgroup-import-file').removeAttr('data-changed');
				hideSaveButton();
				
				message('Success', 'Found ' + tabGroups.length + ' tab group(s). Please select one to import.', activeInfo.settings.notifications.position, '#FFF', 'success', '5000');
			} catch (error) {
				console.error('[BookmarkImporter] Error parsing tab group JSON:', error);
				message('Parse Error', 'Failed to parse JSON file: ' + error.message, activeInfo.settings.notifications.position, '#FFF', 'error', '5000');
				$('#tabgroup-select').html('<option value="">Error parsing file</option>').prop('disabled', true);
				$('#tabgroup-import-button').prop('disabled', true);
				tabGroupData = null;
			}
		};
		
		reader.onerror = function(error) {
			console.error('[BookmarkImporter] File read error:', error);
			message('File Error', 'Failed to read the JSON file', activeInfo.settings.notifications.position, '#FFF', 'error', '5000');
			$('#tabgroup-select').html('<option value="">Error reading file</option>').prop('disabled', true);
			$('#tabgroup-import-button').prop('disabled', true);
			tabGroupData = null;
		};
		
		reader.readAsText(file);
	});
	
	// Handle tab group import button click
	$(document).on('click', '#tabgroup-import-button', function(e) {
		// Prevent form tracking
		e.stopPropagation();
		
		// Clear dirty state
		clearDirtyState();
		
		// Hide save button
		hideSaveButton();
		
		if (!tabGroupData || !tabGroupData.groups || tabGroupData.groups.length === 0) {
			message('Import Error', 'No tab group data available. Please upload a JSON file first.', activeInfo.settings.notifications.position, '#FFF', 'error', '5000');
			return;
		}
		
		let selectedIndex = $('#tabgroup-select').val();
		if (selectedIndex === '' || selectedIndex === null) {
			message('Import Error', 'Please select a tab group to import', activeInfo.settings.notifications.position, '#FFF', 'error', '5000');
			return;
		}
		
		let selectedGroup = tabGroupData.groups[parseInt(selectedIndex)];
		if (!selectedGroup) {
			message('Import Error', 'Selected tab group not found', activeInfo.settings.notifications.position, '#FFF', 'error', '5000');
			return;
		}
		
		let groupId = $('#tabgroup-import-group').val();
		if (groupId === '') groupId = null;
		
		let importType = $('#tabgroup-import-type').val() || 'bookmark';
		let tabType = parseInt($('#tabgroup-import-tabtype').val()) || 1; // Default to iFrame (1)
		
		console.log('[BookmarkImporter] Importing tab group:', selectedGroup.name, 'as', importType, 'with type', tabType);
		addDebugLog('Importing tab group: ' + selectedGroup.name + ' as ' + importType + ' with type ' + tabType);
		
		// Show progress
		$('#tabgroup-import-progress').removeClass('hidden');
		$('#tabgroup-import-results').addClass('hidden');
		$('#tabgroup-import-status').text('Processing tab group...');
		$('#tabgroup-import-progress .progress-bar').css('width', '30%').text('30%');
		
		// Prepare import data
		let importData = {
			groupName: selectedGroup.name,
			tabs: selectedGroup.tabs || [],
			groupId: groupId,
			importType: importType,
			tabType: tabType
		};
		
		$('#tabgroup-import-progress .progress-bar').css('width', '60%').text('60%');
		$('#tabgroup-import-status').text('Importing tabs...');
		
		// Send to API
		organizrAPI2('POST', 'api/v2/plugins/bookmarkimporter/import-tabgroup', importData, true).success(function(data) {
			console.log('[BookmarkImporter] Tab group import response:', data);
			addDebugLog('Tab group import response: ' + JSON.stringify(data, null, 2));
			
			try {
				let response = data.response;
				$('#tabgroup-import-progress .progress-bar').css('width', '100%').text('100%');
				$('#tabgroup-import-status').text('Import complete!');
				
				let resultHtml = '<div class="alert alert-success">';
				resultHtml += '<h4>Tab Group Import Results</h4>';
				resultHtml += '<p><strong>Category:</strong> ' + (response.data.categoryName || selectedGroup.name) + '</p>';
				resultHtml += '<p><strong>Total tabs:</strong> ' + (response.data.total || 0) + '</p>';
				resultHtml += '<p><strong>Imported:</strong> ' + (response.data.imported || 0) + '</p>';
				resultHtml += '<p><strong>Skipped (duplicates):</strong> ' + (response.data.skipped || 0) + '</p>';
				
				if (response.data.errors && response.data.errors.length > 0) {
					resultHtml += '<p><strong>Errors:</strong> ' + response.data.errors.length + '</p>';
					resultHtml += '<ul>';
					$.each(response.data.errors, function(i, error) {
						resultHtml += '<li>' + error + '</li>';
					});
					resultHtml += '</ul>';
				}
				
				// Add verification data if available
				if (response.data.verification) {
					let ver = response.data.verification;
					resultHtml += '<hr><h5>Verification Data</h5>';
					resultHtml += '<p><strong>Expected category_id:</strong> ' + ver.expectedCategoryId + '</p>';
					resultHtml += '<p><strong>Actual category_id in DB:</strong> ' + (ver.actualCategoryId !== null ? ver.actualCategoryId : 'NULL') + '</p>';
					resultHtml += '<p><strong>Tabs found with this category_id:</strong> ' + ver.tabsFound + '</p>';
					if (ver.tabNames && ver.tabNames.length > 0) {
						resultHtml += '<p><strong>Tab names found:</strong></p><ul>';
						$.each(ver.tabNames, function(i, tab) {
							resultHtml += '<li>' + tab.name + ' (category_id: ' + tab.category_id + ')</li>';
						});
						resultHtml += '</ul>';
					}
					if (ver.expectedCategoryId !== ver.actualCategoryId) {
						resultHtml += '<p class="text-danger"><strong>WARNING:</strong> Category ID mismatch!</p>';
					}
					if (ver.tabsFound !== response.data.imported) {
						resultHtml += '<p class="text-warning"><strong>WARNING:</strong> Tab count mismatch! Expected ' + response.data.imported + ', found ' + ver.tabsFound + '</p>';
					}
				}
				
				resultHtml += '</div>';
				
				$('#tabgroup-import-results').html(resultHtml).removeClass('hidden');
				
				message('Import Complete', response.message || 'Tab group imported successfully', activeInfo.settings.notifications.position, '#FFF', 'success', '5000');
				
				// Reset file input
				$('#tabgroup-import-file').val('');
				$('#tabgroup-select').html('<option value="">Please upload a JSON file first</option>').prop('disabled', true);
				$('#tabgroup-import-button').prop('disabled', true);
				tabGroupData = null;
				
				// Reload bookmark tabs if on that page
				if (typeof buildBookmarkTabEditor === 'function') {
					setTimeout(function() {
						buildBookmarkTabEditor();
					}, 1000);
				}
			} catch (e) {
				organizrCatchError(e, data);
				$('#tabgroup-import-progress').addClass('hidden');
			}
		}).fail(function(xhr) {
			console.error('[BookmarkImporter] Tab group import failed:', xhr);
			addDebugLog('ERROR: Tab group import failed - ' + JSON.stringify({
				status: xhr.status,
				statusText: xhr.statusText,
				responseText: xhr.responseText
			}, null, 2));
			OrganizrApiError(xhr, 'Tab Group Import Error');
			$('#tabgroup-import-progress').addClass('hidden');
			$('#tabgroup-import-status').text('Import failed. Please check the error message.');
		});
	});
}

// Parse tab group JSON from various extension formats
function parseTabGroupJSON(jsonData) {
	let tabGroups = [];
	
	if (!jsonData || typeof jsonData !== 'object') {
		return tabGroups;
	}
	
	// Format 1: Tab Groups Exporter format
	// Expected structure: { groups: [{ name: "...", tabs: [{ url: "...", title: "..." }] }] }
	if (jsonData.groups && Array.isArray(jsonData.groups)) {
		$.each(jsonData.groups, function(i, group) {
			if (group.name && group.tabs && Array.isArray(group.tabs)) {
				tabGroups.push({
					name: group.name,
					tabs: group.tabs.map(function(tab) {
						return {
							url: tab.url || tab.URL || '',
							name: tab.title || tab.name || tab.Title || 'Untitled',
							icon: tab.icon || tab.favIconUrl || ''
						};
					}).filter(function(tab) {
						return tab.url && tab.url.trim() !== '';
					})
				});
			}
		});
	}
	
	// Format 2: Session Buddy format
	// Expected structure: { windows: [{ tabs: [{ url: "...", title: "..." }] }] }
	if (tabGroups.length === 0 && jsonData.windows && Array.isArray(jsonData.windows)) {
		$.each(jsonData.windows, function(winIndex, window) {
			if (window.tabs && Array.isArray(window.tabs)) {
				tabGroups.push({
					name: window.name || 'Window ' + (winIndex + 1),
					tabs: window.tabs.map(function(tab) {
						return {
							url: tab.url || tab.URL || '',
							name: tab.title || tab.name || tab.Title || 'Untitled',
							icon: tab.icon || tab.favIconUrl || ''
						};
					}).filter(function(tab) {
						return tab.url && tab.url.trim() !== '';
					})
				});
			}
		});
	}
	
	// Format 3: Tab Session Manager format
	// Expected structure: { sessions: [{ name: "...", windows: [{ tabs: [{ url: "...", title: "..." }] }] }] }
	if (tabGroups.length === 0 && jsonData.sessions && Array.isArray(jsonData.sessions)) {
		$.each(jsonData.sessions, function(i, session) {
			let allTabs = [];
			if (session.windows && Array.isArray(session.windows)) {
				$.each(session.windows, function(j, window) {
					if (window.tabs && Array.isArray(window.tabs)) {
						allTabs = allTabs.concat(window.tabs);
					}
				});
			}
			
			if (allTabs.length > 0) {
				tabGroups.push({
					name: session.name || 'Session ' + (i + 1),
					tabs: allTabs.map(function(tab) {
						return {
							url: tab.url || tab.URL || '',
							name: tab.title || tab.name || tab.Title || 'Untitled',
							icon: tab.icon || tab.favIconUrl || ''
						};
					}).filter(function(tab) {
						return tab.url && tab.url.trim() !== '';
					})
				});
			}
		});
	}
	
	// Format 4: Toby format
	// Expected structure: { collections: [{ name: "...", bookmarks: [{ url: "...", title: "..." }] }] }
	if (tabGroups.length === 0 && jsonData.collections && Array.isArray(jsonData.collections)) {
		$.each(jsonData.collections, function(i, collection) {
			if (collection.bookmarks && Array.isArray(collection.bookmarks)) {
				tabGroups.push({
					name: collection.name || 'Collection ' + (i + 1),
					tabs: collection.bookmarks.map(function(bookmark) {
						return {
							url: bookmark.url || bookmark.URL || '',
							name: bookmark.title || bookmark.name || bookmark.Title || 'Untitled',
							icon: bookmark.icon || bookmark.favIconUrl || ''
						};
					}).filter(function(tab) {
						return tab.url && tab.url.trim() !== '';
					})
				});
			}
		});
	}
	
	// Format 5: Simple array of groups
	if (tabGroups.length === 0 && Array.isArray(jsonData)) {
		$.each(jsonData, function(i, item) {
			if (item.name && item.tabs && Array.isArray(item.tabs)) {
				tabGroups.push({
					name: item.name,
					tabs: item.tabs.map(function(tab) {
						return {
							url: tab.url || tab.URL || '',
							name: tab.title || tab.name || tab.Title || 'Untitled',
							icon: tab.icon || tab.favIconUrl || ''
						};
					}).filter(function(tab) {
						return tab.url && tab.url.trim() !== '';
					})
				});
			}
		});
	}
	
	// Format 6: Simple object with group names as keys and arrays of URL strings as values
	// Example: { "Group Name": ["url1", "url2", ...], "Another Group": ["url3", ...] }
	if (tabGroups.length === 0 && !Array.isArray(jsonData) && typeof jsonData === 'object') {
		// Check if this looks like the simple format (all values are arrays of strings)
		let isSimpleFormat = true;
		let hasGroups = false;
		
		for (let key in jsonData) {
			if (jsonData.hasOwnProperty(key)) {
				hasGroups = true;
				if (!Array.isArray(jsonData[key])) {
					isSimpleFormat = false;
					break;
				}
				// Check if array contains strings (URLs) or objects
				if (jsonData[key].length > 0) {
					if (typeof jsonData[key][0] !== 'string') {
						isSimpleFormat = false;
						break;
					}
				}
			}
		}
		
		if (isSimpleFormat && hasGroups) {
			for (let groupName in jsonData) {
				if (jsonData.hasOwnProperty(groupName) && Array.isArray(jsonData[groupName])) {
					tabGroups.push({
						name: groupName,
						tabs: jsonData[groupName].map(function(url) {
							// Extract a title from the URL
							let title = 'Untitled';
							try {
								let urlObj = new URL(url);
								let hostname = urlObj.hostname.replace('www.', '');
								
								// Special handling for YouTube URLs
								if (hostname.includes('youtube.com') || hostname.includes('youtu.be')) {
									let videoId = urlObj.searchParams.get('v') || urlObj.pathname.split('/').pop();
									if (videoId) {
										title = 'YouTube Video';
									} else {
										title = 'YouTube';
									}
								}
								// Special handling for Google services
								else if (hostname.includes('google.com')) {
									if (urlObj.pathname.includes('/search')) {
										let query = urlObj.searchParams.get('q');
										title = query ? 'Google: ' + query : 'Google Search';
									} else {
										title = 'Google';
									}
								}
								// Special handling for localhost
								else if (hostname === 'localhost' || hostname.startsWith('127.') || hostname.includes('.local')) {
									let pathParts = urlObj.pathname.split('/').filter(function(p) { return p && p !== '#'; });
									if (pathParts.length > 0) {
										title = pathParts[pathParts.length - 1].replace(/[-_]/g, ' ').replace(/#.*$/, '');
										if (!title) title = hostname + urlObj.port;
									} else {
										title = hostname + (urlObj.port ? ':' + urlObj.port : '');
									}
								}
								// For other URLs, try to extract from path
								else {
									let pathParts = urlObj.pathname.split('/').filter(function(p) { return p; });
									if (pathParts.length > 0) {
										// Use last path segment, decoded
										let lastPart = decodeURIComponent(pathParts[pathParts.length - 1]);
										// Remove file extensions and clean up
										lastPart = lastPart.replace(/\.[^/.]+$/, '').replace(/[-_]/g, ' ').replace(/#.*$/, '');
										if (lastPart && lastPart.length > 0) {
											title = lastPart;
										} else {
											title = hostname;
										}
									} else {
										title = hostname;
									}
								}
								
								// Capitalize first letter and limit length
								if (title && title.length > 0) {
									title = title.charAt(0).toUpperCase() + title.slice(1);
									if (title.length > 50) {
										title = title.substring(0, 47) + '...';
									}
								} else {
									title = hostname || 'Untitled';
								}
							} catch (e) {
								// If URL parsing fails, try to extract something from the string
								let match = url.match(/\/\/([^\/]+)/);
								if (match) {
									title = match[1].replace('www.', '');
								} else {
									title = 'Untitled';
								}
							}
							
							return {
								url: url,
								name: title,
								icon: ''
							};
						}).filter(function(tab) {
							return tab.url && tab.url.trim() !== '' && (tab.url.startsWith('http') || tab.url.startsWith('//'));
						})
					});
				}
			}
		}
	}
	
	return tabGroups;
}

// Load groups for tab group import - now uses shared loadAllGroups function
function loadTabGroupGroups(retryCount) {
	// Use the shared function that loads groups once and populates both dropdowns
	loadAllGroups(retryCount);
}

function addDebugLog(message) {
	let debugDiv = $('#bookmark-import-debug');
	let debugContent = $('#bookmark-import-debug-content');
	
	if (debugDiv.length === 0) {
		// Create debug div if it doesn't exist
		$('.panel-body').prepend(
			'<div id="bookmark-import-debug" style="display: block; margin-bottom: 20px; padding: 10px; background: #2a2a2a; border: 1px solid #444; border-radius: 4px;">' +
			'<h5 style="color: #4CAF50; margin-top: 0;">Debug Information <button id="bookmark-import-debug-toggle" class="btn btn-xs btn-default pull-right" style="margin-top: -5px;">Toggle</button></h5>' +
			'<pre id="bookmark-import-debug-content" style="color: #fff; font-size: 12px; max-height: 300px; overflow-y: auto; margin-bottom: 0;"></pre>' +
			'</div>'
		);
		debugContent = $('#bookmark-import-debug-content');
	}
	
	let timestamp = new Date().toLocaleTimeString();
	let logMessage = '[' + timestamp + '] ' + message + '\n';
	debugContent.append(logMessage);
	debugContent.scrollTop(debugContent[0].scrollHeight);
}

