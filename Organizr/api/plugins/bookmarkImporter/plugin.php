<?php
// PLUGIN INFORMATION
$GLOBALS['plugins']['BookmarkImporter'] = array( // Plugin Name
	'name' => 'Browser Import', // Plugin Name
	'author' => 'abengs', // Who wrote the plugin
	'category' => 'Utilities', // One to Two Word Description
	'link' => '', // Link to plugin info
	'license' => 'personal,business', // License Type use , for multiple
	'idPrefix' => 'BOOKMARKIMPORTER', // html element id prefix
	'configPrefix' => 'BOOKMARKIMPORTER', // config file prefix for array items without the hyphen
	'version' => '1.0.0', // SemVer of plugin
	'image' => 'api/plugins/bookmarkImporter/Browser_import.png', // 1:1 non transparent image for plugin
	'settings' => true, // does plugin need a settings modal?
	'bind' => true, // use default bind to make settings page - true or false
	'api' => 'api/v2/plugins/bookmarkimporter/settings', // api route for settings page (all lowercase)
	'homepage' => false // Is plugin for use on homepage? true or false
);

class BookmarkImporter extends Organizr
{
	public function _checkRequest($request)
	{
		$result = false;
		if ($this->config['BOOKMARKIMPORTER-enabled'] && $this->hasDB()) {
			// Check if Bookmark plugin is enabled
			if (isset($this->config['BOOKMARK-enabled']) && $this->config['BOOKMARK-enabled']) {
				$result = true;
			} else {
				$this->setAPIResponse('error', 'Bookmark plugin must be enabled first', 400);
			}
		}
		return $result;
	}

	public function _bookmarkImporterGetSettings()
	{
		return array(
			'custom' => '
				<style>
					/* Hide the save button for this plugin */
					#BOOKMARKIMPORTER-settings-page-save,
					#BOOKMARKIMPORTER-settings-modal .modal-footer button[type="submit"],
					#BOOKMARKIMPORTER-settings-modal .modal-footer .btn-primary:not(#bookmark-import-button),
					#BOOKMARKIMPORTER-settings-modal .modal-footer .btn-success:not(#bookmark-import-button),
					.modal:has(#BOOKMARKIMPORTER-settings-modal) .modal-footer button[type="submit"],
					.modal:has(#BOOKMARKIMPORTER-settings-modal) button.btn-primary:not(#bookmark-import-button),
					.modal:has(#BOOKMARKIMPORTER-settings-modal) #BOOKMARKIMPORTER-settings-page-save {
						display: none !important;
					}
					/* Hide Tab Type by default - JavaScript will show it when "Import As" is set to "regular" */
					#bookmark-import-tabtype-group {
						display: none;
					}
				</style>
				<script>
					// Hide save button when settings modal opens
					$(document).on("DOMNodeInserted", function(e) {
						if ($(e.target).find("#BOOKMARKIMPORTER-settings-modal").length || $(e.target).is("#BOOKMARKIMPORTER-settings-modal")) {
							setTimeout(function() {
								$("#BOOKMARKIMPORTER-settings-modal .modal-footer button[type=\"submit\"]").hide();
								$("#BOOKMARKIMPORTER-settings-modal .modal-footer .btn-primary").not("#bookmark-import-button").hide();
							}, 100);
						}
					});
				</script>
				<div class="row">
					<div class="col-lg-12">
						<div class="panel panel-info">
							<div class="panel-heading">
								<span lang="en">Bookmark Import</span>
							</div>
							<div class="panel-wrapper collapse in" aria-expanded="true">
								<div class="panel-body">
									<div id="bookmark-import-debug" style="display: none; margin-bottom: 20px; padding: 10px; background: #2a2a2a; border: 1px solid #444; border-radius: 4px;">
										<h5 style="color: #4CAF50;">Debug Information</h5>
										<pre id="bookmark-import-debug-content" style="color: #fff; font-size: 12px; max-height: 300px; overflow-y: auto;"></pre>
									</div>
									<div class="form-group">
										<label class="control-label" lang="en">Import Bookmarks from Browser</label>
										<p lang="en">Upload a bookmark file exported from Chrome, Firefox, Edge, or other browsers.</p>
										<input type="file" id="bookmark-import-file" accept=".html,.json" class="form-control">
										<small class="help-block" lang="en">Supported formats: Chrome HTML, Firefox JSON, Edge HTML</small>
									</div>
									<div class="form-group">
										<label class="control-label" lang="en">Import As</label>
										<select id="bookmark-import-type" class="form-control">
											<option value="bookmark" selected>Bookmark Tabs</option>
											<option value="regular">Regular Organizr Tabs</option>
										</select>
										<small class="help-block" lang="en">Choose whether to import as Bookmark Tabs or regular Organizr Tabs.</small>
									</div>
									<div class="form-group">
										<label class="control-label" lang="en">Default Category</label>
										<div class="input-group">
											<select id="bookmark-import-category" class="form-control">
												<option value="">Loading categories...</option>
											</select>
											<span class="input-group-btn">
												<button type="button" class="btn btn-default" id="bookmark-import-create-category" title="Create New Category" lang="en">
													<i class="fa fa-plus"></i> New
												</button>
											</span>
										</div>
										<small class="help-block" lang="en">Select a category for imported bookmarks. Category type depends on "Import As" selection above. Click "New" to create a new category.</small>
										<div id="bookmark-import-new-category-input" style="display: none; margin-top: 10px;">
											<div class="input-group">
												<input type="text" id="bookmark-import-new-category-name" class="form-control" placeholder="Enter category name" maxlength="50" lang="en">
												<span class="input-group-btn">
													<button type="button" class="btn btn-success" id="bookmark-import-create-category-confirm" lang="en">
														<i class="fa fa-check"></i> Create
													</button>
													<button type="button" class="btn btn-default" id="bookmark-import-create-category-cancel" lang="en">
														<i class="fa fa-times"></i> Cancel
													</button>
												</span>
											</div>
										</div>
									</div>
									<div class="form-group">
										<label class="control-label" lang="en">Default Group</label>
										<select id="bookmark-import-group" class="form-control">
											<option value="">Loading groups...</option>
										</select>
										<small class="help-block" lang="en">Select a user group for imported bookmarks.</small>
									</div>
									<div class="form-group" id="bookmark-import-tabtype-group">
										<label class="control-label" lang="en">Tab Type</label>
										<select id="bookmark-import-tabtype" class="form-control">
											<option value="1" selected>iFrame</option>
											<option value="2">New Window</option>
											<option value="0">Organizr</option>
										</select>
										<small class="help-block" lang="en">Note: This only applies if importing as regular tabs. Bookmark tabs always use their own type.</small>
									</div>
									<button type="button" class="btn btn-info btn-rounded waves-effect waves-light" id="bookmark-import-button" lang="en">
										<i class="fa fa-upload"></i> Import Bookmarks
									</button>
									<button type="button" class="btn btn-danger btn-rounded waves-effect waves-light" id="bookmark-clear-button" lang="en" style="margin-left: 10px;">
										<i class="fa fa-trash"></i> Clear All Bookmarks
									</button>
									<div id="bookmark-clear-warning" class="alert alert-warning" style="display: none; margin-top: 10px;" lang="en">
										<strong>Warning:</strong> This will delete ALL bookmarks. This action cannot be undone!
									</div>
									<div id="bookmark-import-progress" class="hidden" style="margin-top: 20px;">
										<div class="progress">
											<div class="progress-bar progress-bar-striped active" role="progressbar" style="width: 0%">
												<span class="sr-only">0% Complete</span>
											</div>
										</div>
										<p id="bookmark-import-status" lang="en">Processing...</p>
									</div>
									<div id="bookmark-import-results" class="hidden" style="margin-top: 20px;"></div>
								</div>
							</div>
						</div>
					</div>
				</div>
				<div class="row" style="margin-top: 20px;">
					<div class="col-lg-12">
						<div class="panel panel-success">
							<div class="panel-heading">
								<span lang="en">Chrome Tab Groups Import</span>
							</div>
							<div class="panel-wrapper collapse in" aria-expanded="true">
								<div class="panel-body">
									<div class="alert alert-info" lang="en" style="position: relative;">
										<strong>Recommended Extension:</strong> <a href="https://chromewebstore.google.com/detail/tab-groups-exporter/hcfnlphlglikfflkikgilkebljgbnica" target="_blank" style="color: #fff; text-decoration: underline; font-weight: bold;">Tab Groups Exporter</a>
										<br><small style="color: #fff;">Install this Chrome extension to export your tab groups as JSON files. After installation, export your tab groups and upload the JSON file below.</small>
									</div>
									<div class="form-group">
										<label class="control-label" lang="en">Import Tab Groups from Chrome</label>
										<p lang="en">Upload a JSON file exported from a Chrome extension (e.g., Tab Groups Exporter, Session Buddy, Tab Session Manager, Toby).</p>
										<input type="file" id="tabgroup-import-file" accept=".json" class="form-control">
										<small class="help-block" lang="en">Supported format: JSON files from tab group export extensions</small>
									</div>
									<div class="form-group">
										<label class="control-label" lang="en">Select Tab Group to Import</label>
										<select id="tabgroup-select" class="form-control" disabled>
											<option value="">Please upload a JSON file first</option>
										</select>
										<small class="help-block" lang="en">Select which tab group to import. A new category will be created with the tab group name.</small>
									</div>
									<div class="form-group">
										<label class="control-label" lang="en">Import As</label>
										<select id="tabgroup-import-type" class="form-control">
											<option value="bookmark">Bookmark Tabs</option>
											<option value="regular">Regular Organizr Tabs</option>
										</select>
										<small class="help-block" lang="en">Choose whether to import as Bookmark Tabs or regular Organizr Tabs.</small>
									</div>
									<div class="form-group">
										<label class="control-label" lang="en">Default Group</label>
										<select id="tabgroup-import-group" class="form-control">
											<option value="">Loading groups...</option>
										</select>
										<small class="help-block" lang="en">Select a user group for imported tabs.</small>
									</div>
									<div class="form-group">
										<label class="control-label" lang="en">Tab Type</label>
										<select id="tabgroup-import-tabtype" class="form-control">
											<option value="1" selected>iFrame</option>
											<option value="2">New Window</option>
											<option value="0">Organizr</option>
										</select>
										<small class="help-block" lang="en">Note: This only applies when importing as regular tabs. Bookmark tabs always use their own type.</small>
									</div>
									<button type="button" class="btn btn-success btn-rounded waves-effect waves-light" id="tabgroup-import-button" lang="en" disabled>
										<i class="fa fa-upload"></i> Import Tab Group
									</button>
									<div id="tabgroup-import-progress" class="hidden" style="margin-top: 20px;">
										<div class="progress">
											<div class="progress-bar progress-bar-striped active" role="progressbar" style="width: 0%">
												<span class="sr-only">0% Complete</span>
											</div>
										</div>
										<p id="tabgroup-import-status" lang="en">Processing...</p>
									</div>
									<div id="tabgroup-import-results" class="hidden" style="margin-top: 20px;"></div>
								</div>
							</div>
						</div>
					</div>
				</div>
			'
		);
	}

	public function _parseChromeBookmarks($htmlContent)
	{
		$bookmarks = array();
		
		// Check if DOMDocument is available
		if (class_exists('DOMDocument')) {
			return $this->_parseChromeBookmarksWithDOM($htmlContent);
		} else {
			// Fallback to regex-based parsing
			return $this->_parseChromeBookmarksWithRegex($htmlContent);
		}
	}
	
	private function _parseChromeBookmarksWithDOM($htmlContent)
	{
		$bookmarks = array();
		$dom = new DOMDocument();
		$loadResult = @$dom->loadHTML($htmlContent);
		
		if (!$loadResult) {
			return $bookmarks;
		}
		
		$xpath = new DOMXPath($dom);
		
		// Find all anchor tags (bookmarks)
		$links = $xpath->query('//a[@href]');
		
		foreach ($links as $link) {
			$href = $link->getAttribute('href');
			$text = trim($link->nodeValue);
			$addDate = $link->getAttribute('add_date');
			$icon = $link->getAttribute('icon');
			
			// Skip empty or invalid bookmarks
			if (empty($href) || empty($text) || $href === 'javascript:void(0)') {
				continue;
			}
			
			// Get folder path (parent folders)
			$folderPath = array();
			$parent = $link->parentNode;
			$depth = 0;
			while ($parent && $parent->nodeName !== 'body' && $depth < 10) {
				if ($parent->nodeName === 'h3') {
					$folderName = trim($parent->nodeValue);
					if (!empty($folderName)) {
						array_unshift($folderPath, $folderName);
					}
				}
				$parent = $parent->parentNode;
				$depth++;
			}
			
			$bookmarks[] = array(
				'name' => $text,
				'url' => $href,
				'folder' => implode(' > ', $folderPath),
				'add_date' => $addDate,
				'icon' => $icon
			);
		}
		
		return $bookmarks;
	}
	
	private function _parseChromeBookmarksWithRegex($htmlContent)
	{
		$bookmarks = array();
		
		// Track folder hierarchy - Chrome uses DL tags to nest folders
		$folderStack = array();
		
		// Normalize line endings
		$content = str_replace(array("\r\n", "\r"), "\n", $htmlContent);
		
		// Process line by line to track folder hierarchy properly
		$lines = explode("\n", $content);
		$dlDepth = 0;
		$lastFolderDepth = -1;
		
		foreach ($lines as $line) {
			$line = trim($line);
			if (empty($line)) {
				continue;
			}
			
			// Track DL opening tags (increase depth)
			if (preg_match('/<DL[^>]*>/i', $line)) {
				$dlDepth++;
				continue;
			}
			
			// Track DL closing tags (decrease depth, pop folder if needed)
			if (preg_match('/<\/DL>/i', $line)) {
				// When a DL closes, pop the last folder if we're at the same or deeper depth
				if ($dlDepth <= $lastFolderDepth && !empty($folderStack)) {
					array_pop($folderStack);
					$lastFolderDepth = -1;
				}
				$dlDepth--;
				continue;
			}
			
			// Check for folder headers: <DT><H3>Folder Name</H3>
			if (preg_match('/<DT[^>]*>\s*<H3[^>]*>(.*?)<\/H3>/is', $line, $folderMatch)) {
				$folderName = html_entity_decode(trim(strip_tags($folderMatch[1])), ENT_QUOTES | ENT_HTML401, 'UTF-8');
				if (!empty($folderName) && $folderName !== 'Bookmarks bar' && $folderName !== 'Bookmarks Menu') {
					// Adjust folder stack based on depth
					while (count($folderStack) >= $dlDepth && !empty($folderStack)) {
						array_pop($folderStack);
					}
					$folderStack[] = $folderName;
					$lastFolderDepth = $dlDepth;
				}
				continue;
			}
			
			// Check for bookmark links: <DT><A HREF="url" ...>Bookmark Name</A>
			if (preg_match('/<DT[^>]*>\s*<A[^>]+HREF=["\']([^"\']+)["\'][^>]*>(.*?)<\/A>/is', $line, $linkMatch)) {
				$href = html_entity_decode($linkMatch[1], ENT_QUOTES | ENT_HTML401, 'UTF-8');
				$text = html_entity_decode(strip_tags($linkMatch[2]), ENT_QUOTES | ENT_HTML401, 'UTF-8');
				$text = trim($text);
				
				// Extract attributes
				$addDate = '';
				$icon = '';
				if (preg_match('/ADD_DATE=["\']([^"\']+)["\']/i', $line, $dateMatch)) {
					$addDate = $dateMatch[1];
				}
				if (preg_match('/ICON=["\']([^"\']+)["\']/i', $line, $iconMatch)) {
					$icon = $iconMatch[1];
				}
				
				// Skip empty or invalid bookmarks
				if (empty($href) || empty($text) || $href === 'javascript:void(0)') {
					continue;
				}
				
				$bookmarks[] = array(
					'name' => $text,
					'url' => $href,
					'folder' => implode(' > ', $folderStack),
					'add_date' => $addDate,
					'icon' => $icon
				);
			}
		}
		
		return $bookmarks;
	}

	public function _parseFirefoxBookmarks($jsonContent)
	{
		$bookmarks = array();
		$data = json_decode($jsonContent, true);
		
		if (!$data) {
			return $bookmarks;
		}
		
		if (!isset($data['children'])) {
			return $bookmarks;
		}
		
		$processNode = function($node, $folderPath = array()) use (&$processNode, &$bookmarks) {
			if (isset($node['type'])) {
				if ($node['type'] === 'text/x-moz-place-container') {
					// It's a folder
					$folderName = isset($node['title']) ? $node['title'] : '';
					$newPath = $folderPath;
					if (!empty($folderName)) {
						$newPath[] = $folderName;
					}
					
					if (isset($node['children'])) {
						foreach ($node['children'] as $child) {
							$processNode($child, $newPath);
						}
					}
				} elseif ($node['type'] === 'text/x-moz-place') {
					// It's a bookmark
					if (isset($node['uri']) && isset($node['title'])) {
						$bookmarks[] = array(
							'name' => $node['title'],
							'url' => $node['uri'],
							'folder' => implode(' > ', $folderPath),
							'add_date' => isset($node['dateAdded']) ? $node['dateAdded'] : '',
							'icon' => isset($node['iconUri']) ? $node['iconUri'] : ''
						);
					}
				}
			}
		};
		
		foreach ($data['children'] as $child) {
			$processNode($child);
		}
		
		return $bookmarks;
	}

	public function _getBookmarkCategoriesFromDB()
	{
		if (!$this->hasDB()) {
			if (isset($this->logger)) {
				$this->logger->warning('Database not available for fetching bookmark categories');
			}
			return array();
		}
		
		try {
			$response = array(
				array(
					'function' => 'fetchAll',
					'query' => 'SELECT * FROM `BOOKMARK-categories` ORDER BY `order` ASC',
					'key' => 'categories'
				)
			);
			$result = $this->processQueries($response);
			
			// processQueries with 'key' returns an array with the key as the index
			if (is_array($result) && isset($result['categories']) && is_array($result['categories'])) {
				return $result['categories'];
			}
			
			// Fallback: processQueries returns an array where the first element is the result
			if (is_array($result) && isset($result[0]) && is_array($result[0])) {
				return $result[0];
			}
			
			// If result structure is different, try to handle it
			if (is_array($result) && !empty($result)) {
				// Check if it's already a flat array of categories
				if (isset($result[0]['category']) || isset($result[0]['category_id'])) {
					return $result;
				}
				// Otherwise return the first element
				return isset($result[0]) ? $result[0] : array();
			}
			
			return array();
		} catch (Exception $e) {
			if (isset($this->logger)) {
				$this->logger->error('Error fetching bookmark categories: ' . $e->getMessage());
			}
			return array();
		} catch (Error $e) {
			if (isset($this->logger)) {
				$this->logger->error('Fatal error fetching bookmark categories: ' . $e->getMessage());
			}
			return array();
		}
	}
	
	public function _getRegularCategoriesFromDB()
	{
		if (!$this->hasDB()) {
			if (isset($this->logger)) {
				$this->logger->warning('Database not available for fetching regular categories');
			}
			return array();
		}
		
		try {
			$response = array(
				array(
					'function' => 'fetchAll',
					'query' => 'SELECT * FROM `categories` ORDER BY `order` ASC',
					'key' => 'categories'
				)
			);
			$result = $this->processQueries($response);
			
			// processQueries with 'key' returns an array with the key as the index
			if (is_array($result) && isset($result['categories']) && is_array($result['categories'])) {
				return $result['categories'];
			}
			
			// Fallback: processQueries returns an array where the first element is the result
			if (is_array($result) && isset($result[0]) && is_array($result[0])) {
				return $result[0];
			}
			
			// If result structure is different, try to handle it
			if (is_array($result) && !empty($result)) {
				// Check if it's already a flat array of categories
				if (isset($result[0]['category']) || isset($result[0]['category_id'])) {
					return $result;
				}
				// Otherwise return the first element
				return isset($result[0]) ? $result[0] : array();
			}
			
			return array();
		} catch (Exception $e) {
			if (isset($this->logger)) {
				$this->logger->error('Error fetching regular categories: ' . $e->getMessage());
			}
			return array();
		} catch (Error $e) {
			if (isset($this->logger)) {
				$this->logger->error('Fatal error fetching regular categories: ' . $e->getMessage());
			}
			return array();
		}
	}
	
	public function _importBookmarks($bookmarks, $categoryId = null, $groupId = null, $importType = 'bookmark', $tabType = 1)
	{
		if (empty($bookmarks)) {
			$this->setAPIResponse('error', 'No bookmarks to import', 400);
			return false;
		}
		
		// Initialize Bookmark object only if importing as bookmark tabs
		$Bookmark = null;
		if ($importType === 'bookmark') {
			if (!class_exists('Bookmark')) {
				$this->setAPIResponse('error', 'Bookmark plugin class not found', 500);
				return false;
			}
			
			try {
				$Bookmark = new Bookmark();
			} catch (Exception $e) {
				$this->setAPIResponse('error', 'Failed to instantiate Bookmark class: ' . $e->getMessage(), 500);
				return false;
			}
		}
		
		// Get default category if not provided
		if (!$categoryId) {
			if ($importType === 'bookmark') {
				// Try to get default category from bookmark categories
				$allCategories = $this->_getBookmarkCategoriesFromDB();
				foreach ($allCategories as $cat) {
					if (isset($cat['default']) && $cat['default'] == 1) {
						$categoryId = isset($cat['category_id']) ? $cat['category_id'] : null;
						break;
					}
				}
			}
			// For regular tabs, we'll create categories based on folders if no category is selected
		}
		
		// Get default group if not provided
		if (!$groupId) {
			$groupId = $this->getDefaultGroupId();
		}
		
		$imported = 0;
		$skipped = 0;
		$errors = array();
		
		// If a category was explicitly selected, use it for all bookmarks
		// Otherwise, create categories based on bookmark folders
		$useSelectedCategory = !empty($categoryId);
		
		$folderCategories = array();
		$bookmarkCategories = array();
		
		if ($useSelectedCategory) {
			// Use the selected category for all bookmarks
			if (isset($this->logger)) {
				$this->logger->info('Using selected category ID: ' . $categoryId . ' for all bookmarks');
			}
		} else {
			// Group bookmarks by folder to create categories
			foreach ($bookmarks as $bookmark) {
				$folder = !empty($bookmark['folder']) ? $bookmark['folder'] : 'Imported';
				
				if (!isset($folderCategories[$folder])) {
					$folderCategories[$folder] = array();
				}
				$folderCategories[$folder][] = $bookmark;
			}
			
			// Get all existing categories from database (bookmark or regular depending on import type)
			if ($importType === 'bookmark') {
				$allCategories = $this->_getBookmarkCategoriesFromDB();
			} else {
				$allCategories = $this->_getRegularCategoriesFromDB();
			}
			
			// Create categories for folders
			foreach ($folderCategories as $folderName => $folderBookmarks) {
				// Check if category exists
				$categoryExists = false;
				$existingCategoryId = null;
				
				foreach ($allCategories as $cat) {
					if (isset($cat['category']) && $cat['category'] === $folderName) {
						$categoryExists = true;
						$existingCategoryId = isset($cat['category_id']) ? $cat['category_id'] : (isset($cat['id']) ? $cat['id'] : null);
						break;
					}
				}
				
				// Create category if it doesn't exist
				if (!$categoryExists) {
					if ($importType === 'bookmark') {
						$categoryData = array('category' => $folderName);
						if (method_exists($Bookmark, '_addCategory')) {
							$result = $Bookmark->_addCategory($categoryData);
							if ($result) {
								// Refresh categories list to get the newly created category ID
								$allCategories = $this->_getBookmarkCategoriesFromDB();
								foreach ($allCategories as $cat) {
									if (isset($cat['category']) && $cat['category'] === $folderName) {
										$existingCategoryId = $cat['category_id'];
										break;
									}
								}
							}
						}
					} else {
						// Create regular category
						$categoryData = array(
							'category' => $folderName,
							'image' => 'fontawesome::folder'
						);
						$this->setAPIResponse(null, null);
						$result = $this->addCategory($categoryData);
						if ($result) {
							// Refresh categories list
							$allCategories = $this->_getRegularCategoriesFromDB();
							foreach ($allCategories as $cat) {
								if (isset($cat['category']) && $cat['category'] === $folderName) {
									$existingCategoryId = isset($cat['category_id']) ? $cat['category_id'] : (isset($cat['id']) ? $cat['id'] : null);
									break;
								}
							}
						}
					}
				}
				
				$bookmarkCategories[$folderName] = $existingCategoryId ?: $categoryId;
			}
		}
		
		// Import bookmarks
		// Track names to handle duplicates after truncation
		$usedNames = array();
		
		foreach ($bookmarks as $bookmark) {
			// Use selected category if provided, otherwise use folder-based category
			if ($useSelectedCategory) {
				$useCategoryId = $categoryId;
			} else {
				$folder = !empty($bookmark['folder']) ? $bookmark['folder'] : 'Imported';
				$useCategoryId = isset($bookmarkCategories[$folder]) ? $bookmarkCategories[$folder] : $categoryId;
			}
			
			// Truncate name early (max 45 characters to account for sanitization)
			// sanitizeUserString might modify the string (e.g., HTML entity encoding),
			// so we truncate to 45 to be safe and leave room for any modifications
			$bookmarkName = mb_substr($bookmark['name'], 0, 45, 'UTF-8');
			
			// Handle duplicate names after truncation by appending a number
			$originalName = $bookmarkName;
			$counter = 1;
			while (isset($usedNames[$bookmarkName])) {
				$suffix = ' (' . $counter . ')';
				$maxLength = 45 - mb_strlen($suffix, 'UTF-8');
				$bookmarkName = mb_substr($originalName, 0, $maxLength, 'UTF-8') . $suffix;
				$counter++;
			}
			$usedNames[$bookmarkName] = true;
			
			// Validate and truncate URL if needed (max 500 chars for safety)
			$bookmarkUrl = $bookmark['url'];
			if (empty($bookmarkUrl)) {
				$errors[] = 'Empty URL for: ' . $bookmarkName;
				continue;
			}
			
			// Truncate very long URLs (some URLs can be extremely long with tracking parameters)
			if (strlen($bookmarkUrl) > 500) {
				// Try to preserve the base URL by truncating at a safe point
				$parsedUrl = parse_url($bookmarkUrl);
				if ($parsedUrl && isset($parsedUrl['scheme']) && isset($parsedUrl['host'])) {
					$baseUrl = $parsedUrl['scheme'] . '://' . $parsedUrl['host'] . (isset($parsedUrl['path']) ? $parsedUrl['path'] : '');
					if (strlen($baseUrl) <= 500) {
						$bookmarkUrl = $baseUrl;
					} else {
						$bookmarkUrl = mb_substr($bookmarkUrl, 0, 500, 'UTF-8');
					}
				} else {
					$bookmarkUrl = mb_substr($bookmarkUrl, 0, 500, 'UTF-8');
				}
			}
			
			// Basic URL validation (allow longer URLs)
			if (!preg_match('/^https?:\/\/.+/i', $bookmarkUrl)) {
				$errors[] = 'Invalid URL format for: ' . $bookmarkName . ' (' . mb_substr($bookmarkUrl, 0, 50) . '...)';
				continue;
			}
			
			// Check if tab already exists
			$exists = false;
			
			if ($importType === 'bookmark') {
				// Check bookmark tabs
				$nameTaken = false;
				if (method_exists($Bookmark, '_isBookmarkTabNameTaken')) {
					$existing = $Bookmark->_isBookmarkTabNameTaken($bookmarkName);
					if (!empty($existing)) {
						$nameTaken = true;
						// Check if URL matches
						foreach ($existing as $existingTab) {
							if (isset($existingTab['url'])) {
								$existingUrl = $existingTab['url'];
								if ($existingUrl === $bookmarkUrl || 
									(strlen($existingUrl) > 500 && mb_substr($existingUrl, 0, 500) === $bookmarkUrl) ||
									(strlen($bookmarkUrl) > 500 && $existingUrl === mb_substr($bookmarkUrl, 0, 500))) {
									$exists = true;
									$skipped++;
									break;
								}
							}
						}
						// If name is taken but URL doesn't match, skip it
						if (!$exists && $nameTaken) {
							$exists = true;
							$skipped++;
						}
					}
				}
			} else {
				// Check regular tabs
				if ($this->isTabNameTaken($bookmarkName)) {
					$exists = true;
					$skipped++;
				}
			}
			
			if (!$exists) {
				if ($importType === 'bookmark') {
					// Bookmark tabs
					// Generate default colors
					$backgroundColors = array('#3498db', '#2ecc71', '#e74c3c', '#f39c12', '#9b59b6', '#1abc9c', '#34495e');
					$backgroundColor = $backgroundColors[array_rand($backgroundColors)];
					$textColor = '#ffffff';
					
					// Try to get favicon or use default icon
					$image = 'fontawesome::book';
					if (!empty($bookmark['icon'])) {
						$image = 'url::' . $bookmark['icon'];
					}
					
					$tabData = array(
						'name' => $bookmarkName,
						'url' => $bookmarkUrl,
						'category_id' => $useCategoryId,
						'group_id' => $groupId,
						'image' => $image,
						'background_color' => $backgroundColor,
						'text_color' => $textColor,
						'enabled' => 1
					);
					
					if (method_exists($Bookmark, '_addTab')) {
						// Clear any previous API response
						$Bookmark->setAPIResponse(null, null);
						
						$result = $Bookmark->_addTab($tabData);
						
						if ($result) {
							$imported++;
						} else {
							$errorMsg = 'Failed to import: ' . $bookmarkName;
							$errorDetails = array();
							
							if (isset($GLOBALS['api']['response']['message'])) {
								$errorDetails[] = $GLOBALS['api']['response']['message'];
							}
							
							if (!empty($errorDetails)) {
								$errorMsg .= ' - ' . implode('; ', $errorDetails);
							} else {
								$errorMsg .= ' - Unknown error (check logs)';
							}
							
							$errors[] = $errorMsg;
						}
					} else {
						$errors[] = 'Bookmark plugin method not available';
						break;
					}
				} else {
					// Regular tabs
					// Ensure category_id is set and is a valid integer
					if (!$useCategoryId || !is_numeric($useCategoryId)) {
						$errors[] = 'Invalid category ID for: ' . $bookmarkName;
						continue;
					}
					
					$useCategoryId = (int)$useCategoryId;
					
					// Try to get favicon or use default icon
					$image = 'fontawesome::globe';
					if (!empty($bookmark['icon'])) {
						$image = 'url::' . $bookmark['icon'];
					}
					
					$tabData = array(
						'name' => $bookmarkName,
						'url' => $bookmarkUrl,
						'category_id' => (int)$useCategoryId,
						'group_id' => $groupId ? (int)$groupId : null,
						'image' => $image,
						'enabled' => 1,
						'type' => (int)$tabType // Use selected tab type
					);
					
					// Clear any previous API response
					$this->setAPIResponse(null, null);
					
					$result = $this->addTab($tabData);
					
					if ($result) {
						$imported++;
					} else {
						$errorMsg = 'Failed to import: ' . $bookmarkName;
						$errorDetails = array();
						
						if (isset($GLOBALS['api']['response']['message'])) {
							$errorDetails[] = $GLOBALS['api']['response']['message'];
						}
						
						if (!empty($errorDetails)) {
							$errorMsg .= ' - ' . implode('; ', $errorDetails);
						} else {
							$errorMsg .= ' - Unknown error (check logs)';
						}
						
						$errors[] = $errorMsg;
						
						if (isset($this->logger)) {
							$this->logger->warning('Failed to import regular tab: ' . $bookmarkName . ' | URL: ' . mb_substr($bookmarkUrl, 0, 100));
						}
					}
				}
			}
		}
		
		return array(
			'imported' => $imported,
			'skipped' => $skipped,
			'errors' => $errors,
			'total' => count($bookmarks)
		);
	}

	public function _processBookmarkFile($fileContent, $fileType)
	{
		$bookmarks = array();
		
		if ($fileType === 'chrome' || $fileType === 'edge') {
			$bookmarks = $this->_parseChromeBookmarks($fileContent);
		} elseif ($fileType === 'firefox') {
			$bookmarks = $this->_parseFirefoxBookmarks($fileContent);
		} else {
			// Try to auto-detect
			if (strpos($fileContent, '<!DOCTYPE NETSCAPE-Bookmark-file-1>') !== false || 
				strpos($fileContent, '<!DOCTYPE html>') !== false) {
				$bookmarks = $this->_parseChromeBookmarks($fileContent);
			} elseif (json_decode($fileContent) !== null) {
				$bookmarks = $this->_parseFirefoxBookmarks($fileContent);
			}
		}
		
		return $bookmarks;
	}
	
	public function _clearAllBookmarks()
	{
		if (!$this->hasDB()) {
			if (isset($this->logger)) {
				$this->logger->error('Database not available for clearing bookmarks');
			}
			return false;
		}
		
		try {
			// Delete all bookmarks from BOOKMARK-tabs table
			$response = array(
				array(
					'function' => 'query',
					'query' => 'DELETE FROM `BOOKMARK-tabs`'
				)
			);
			
			$result = $this->processQueries($response);
			
			// Get count of deleted records (if available)
			$deletedCount = 0;
			if (is_array($result) && isset($result[0])) {
				// Try to get affected rows count
				if (isset($result[0]['affected_rows'])) {
					$deletedCount = $result[0]['affected_rows'];
				}
			}
			
			// Log the action
			if (isset($this->logger)) {
				$this->logger->info('Cleared all bookmarks from database');
			}
			
			return $deletedCount;
		} catch (Exception $e) {
			if (isset($this->logger)) {
				$this->logger->error('Error clearing bookmarks: ' . $e->getMessage());
			}
			return false;
		} catch (Error $e) {
			if (isset($this->logger)) {
				$this->logger->error('Fatal error clearing bookmarks: ' . $e->getMessage());
			}
			return false;
		}
	}
	
	public function _importTabGroup($groupName, $tabs, $groupId = null, $importType = 'bookmark', $tabType = 1)
	{
		if (empty($groupName) || empty($tabs) || !is_array($tabs)) {
			$this->setAPIResponse('error', 'Invalid tab group data', 400);
			return false;
		}
		
		// Get default group if not provided
		if (!$groupId) {
			$groupId = $this->getDefaultGroupId();
		}
		
		// Sanitize category name
		$categoryName = $this->sanitizeUserString($groupName);
		if (empty($categoryName)) {
			$categoryName = 'Imported Tab Group';
		}
		
		$categoryId = null;
		$categoryExists = false;
		
		if ($importType === 'bookmark') {
			// Bookmark tabs - use Bookmark plugin
			// Check if bookmark category already exists
			$allCategories = $this->_getBookmarkCategoriesFromDB();
			foreach ($allCategories as $cat) {
				if (isset($cat['category']) && $cat['category'] === $categoryName) {
					$categoryExists = true;
					$categoryId = isset($cat['category_id']) ? $cat['category_id'] : null;
					break;
				}
			}
			
			// Create bookmark category if it doesn't exist
			if (!$categoryExists) {
				// Initialize Bookmark object for category creation
				if (!class_exists('Bookmark')) {
					$this->setAPIResponse('error', 'Bookmark plugin class not found', 500);
					return false;
				}
				
				try {
					$Bookmark = new Bookmark();
				} catch (Exception $e) {
					$this->setAPIResponse('error', 'Failed to instantiate Bookmark class: ' . $e->getMessage(), 500);
					return false;
				}
				
				$categoryData = array('category' => $categoryName);
				if (method_exists($Bookmark, '_addCategory')) {
					$result = $Bookmark->_addCategory($categoryData);
					if ($result) {
						// Refresh categories list to get the newly created category ID
						$allCategories = $this->_getBookmarkCategoriesFromDB();
						foreach ($allCategories as $cat) {
							if (isset($cat['category']) && $cat['category'] === $categoryName) {
								$categoryId = $cat['category_id'];
								break;
							}
						}
					} else {
						$this->setAPIResponse('error', 'Failed to create bookmark category', 500);
						return false;
					}
				} else {
					$this->setAPIResponse('error', 'Bookmark plugin method not available', 500);
					return false;
				}
			}
		} else {
			// Regular tabs - use Organizr categories
			if (!$this->hasDB()) {
				$this->setAPIResponse('error', 'Database not available', 500);
				return false;
			}
			
			// Get all regular categories
			$response = array(
				array(
					'function' => 'fetchAll',
					'query' => 'SELECT * FROM `categories` ORDER BY `order` ASC',
					'key' => 'categories'
				)
			);
			$result = $this->processQueries($response);
			$allCategories = isset($result['categories']) ? $result['categories'] : array();
			
			// Check if category already exists
			foreach ($allCategories as $cat) {
				if (isset($cat['category']) && $cat['category'] === $categoryName) {
					$categoryExists = true;
						// Use category_id (not id) - tabs table references category_id
						$categoryId = isset($cat['category_id']) ? (int)$cat['category_id'] : null;
					if (!$categoryId) {
						// If we found the category but no ID, try to get it from the database directly
						$response = array(
							array(
								'function' => 'fetch',
								'query' => array(
									'SELECT * FROM `categories` WHERE `category` = ?',
									$categoryName
								),
								'key' => 'category'
							)
						);
						$queryResult = $this->processQueries($response);
						if (isset($queryResult['category']) && is_array($queryResult['category'])) {
							$cat = $queryResult['category'];
							$categoryId = isset($cat['id']) ? (int)$cat['id'] : (isset($cat['category_id']) ? (int)$cat['category_id'] : null);
						}
					}
					break;
				}
			}
			
			// Create regular category if it doesn't exist
			if (!$categoryExists) {
				$categoryData = array(
					'category' => $categoryName,
					'image' => 'fontawesome::folder' // Default icon
				);
				
				// Clear any previous API response
				$this->setAPIResponse(null, null);
				
				$result = $this->addCategory($categoryData);
				if ($result) {
					// Try to get insert ID from database connection
					if (method_exists($this->db, 'getInsertId')) {
						$insertId = $this->db->getInsertId();
						if ($insertId) {
							$categoryId = $insertId;
						}
					}
					
					// If not found via insert ID, query by category name
					if (!$categoryId) {
						$response = array(
							array(
								'function' => 'fetch',
								'query' => array(
									'SELECT * FROM `categories` WHERE `category` = ?',
									$categoryName
								),
								'key' => 'category'
							)
						);
						$queryResult = $this->processQueries($response);
						if (isset($queryResult['category']) && is_array($queryResult['category'])) {
							$cat = $queryResult['category'];
						// Use category_id (not id) - tabs table references category_id
						$categoryId = isset($cat['category_id']) ? (int)$cat['category_id'] : null;
						}
					}
					
					// Last resort: query all categories and find by name
					if (!$categoryId) {
						$response = array(
							array(
								'function' => 'fetchAll',
								'query' => 'SELECT * FROM `categories` ORDER BY `id` DESC LIMIT 50',
								'key' => 'categories'
							)
						);
						$result = $this->processQueries($response);
						$allCategories = isset($result['categories']) ? $result['categories'] : array();
						foreach ($allCategories as $cat) {
							// Use category_id (not id) - tabs table references category_id
							$catId = isset($cat['category_id']) ? (int)$cat['category_id'] : null;
							if (isset($cat['category']) && $cat['category'] === $categoryName && $catId) {
								$categoryId = $catId;
								break;
							}
						}
					}
					
					// If still no ID, log error and return false
					if (!$categoryId) {
						if (isset($this->logger)) {
							$this->logger->error('Failed to retrieve category ID after creation. Category name: ' . $categoryName);
						}
						$this->setAPIResponse('error', 'Failed to get category ID after creation', 500);
						return false;
					}
				} else {
						// Check if error was due to category already existing
						if (isset($GLOBALS['api']['response']['message']) && 
							strpos($GLOBALS['api']['response']['message'], 'already taken') !== false) {
							// Category was created between our check and creation, refresh and find it
							$response = array(
								array(
									'function' => 'fetch',
									'query' => array(
										'SELECT * FROM `categories` WHERE `category` = ?',
										$categoryName
									),
									'key' => 'category'
								)
							);
							$queryResult = $this->processQueries($response);
							if (isset($queryResult['category']) && is_array($queryResult['category'])) {
								$cat = $queryResult['category'];
								$categoryId = isset($cat['id']) ? (int)$cat['id'] : (isset($cat['category_id']) ? (int)$cat['category_id'] : null);
								$categoryExists = true;
							} else {
								// Last resort: query all categories
								$response = array(
									array(
										'function' => 'fetchAll',
										'query' => 'SELECT * FROM `categories` ORDER BY `id` DESC LIMIT 50',
										'key' => 'categories'
									)
								);
								$result = $this->processQueries($response);
								$allCategories = isset($result['categories']) ? $result['categories'] : array();
								foreach ($allCategories as $cat) {
									$catId = isset($cat['category_id']) ? (int)$cat['category_id'] : null;
									if (isset($cat['category']) && $cat['category'] === $categoryName && $catId) {
										$categoryId = $catId;
										$categoryExists = true;
										break;
									}
								}
							}
						} else {
							$this->setAPIResponse('error', 'Failed to create category: ' . (isset($GLOBALS['api']['response']['message']) ? $GLOBALS['api']['response']['message'] : 'Unknown error'), 500);
							return false;
						}
					}
				}
			}
		
		// Final check - if we still don't have a category ID, try one more time to find it by name
		if (!$categoryId) {
			$response = array(
				array(
					'function' => 'fetch',
					'query' => array(
						'SELECT * FROM `categories` WHERE `category` = ?',
						$categoryName
					),
					'key' => 'category'
				)
			);
			$queryResult = $this->processQueries($response);
			if (isset($queryResult['category']) && is_array($queryResult['category'])) {
				$cat = $queryResult['category'];
				$categoryId = isset($cat['id']) ? (int)$cat['id'] : (isset($cat['category_id']) ? (int)$cat['category_id'] : null);
				if ($categoryId) {
					$categoryExists = true;
				}
			}
		}
		
		// If we still don't have a category ID and the category doesn't exist, we need to create it
		// This should have been handled above, but if we get here, something went wrong
		if (!$categoryId && !$categoryExists) {
			// Try to create the category now
			if ($importType === 'regular') {
				$categoryData = array(
					'category' => $categoryName,
					'image' => 'fontawesome::folder'
				);
				
				$this->setAPIResponse(null, null);
				$result = $this->addCategory($categoryData);
				if ($result) {
					// Wait a moment for the database to commit (if needed)
					// Then get the newly created category ID
					$response = array(
						array(
							'function' => 'fetch',
							'query' => array(
								'SELECT * FROM `categories` WHERE `category` = ?',
								$categoryName
							),
							'key' => 'category'
						)
					);
					$queryResult = $this->processQueries($response);
					if (isset($queryResult['category']) && is_array($queryResult['category'])) {
						$cat = $queryResult['category'];
						$categoryId = isset($cat['category_id']) ? (int)$cat['category_id'] : null;
						$categoryExists = true;
					} else {
						// Category creation might have succeeded but we can't find it
						// Try one more time with a slight delay
						usleep(100000); // 100ms delay
						$queryResult = $this->processQueries($response);
						if (isset($queryResult['category']) && is_array($queryResult['category'])) {
							$cat = $queryResult['category'];
							$categoryId = isset($cat['category_id']) ? (int)$cat['category_id'] : null;
							$categoryExists = true;
						}
					}
				}
			}
		}
		
		// Now verify we have a valid category ID
		if (!$categoryId || !is_numeric($categoryId)) {
			if (isset($this->logger)) {
				$this->logger->warning('Failed to get or create category ID for category: ' . $categoryName . ' | Category ID: ' . var_export($categoryId, true));
			}
			$this->setAPIResponse('error', 'Failed to get or create category ID for category: ' . $categoryName, 500);
			return false;
		}
		
		// CRITICAL: Always query by name to get the ACTUAL category_id from the database
		// This is the source of truth - we MUST use what's actually in the database
		$response = array(
			array(
				'function' => 'fetch',
				'query' => array(
					'SELECT `id`, `category_id`, `category` FROM `categories` WHERE `category` = ?',
					$categoryName
				),
				'key' => 'category'
			)
		);
		$verifyResult = $this->processQueries($response);
		if (isset($verifyResult['category']) && is_array($verifyResult['category'])) {
			// Use category_id from the database query - this is what tabs table references
			$verifiedCategory = $verifyResult['category'];
			$verifiedId = isset($verifiedCategory['category_id']) ? (int)$verifiedCategory['category_id'] : null;
			// Note: category_id can be 0 for "Unsorted", but for new categories it should be > 0
			if ($verifiedId !== null) {
				// IMPORTANT: Always use the actual category_id from the database, not what we calculated
				$categoryId = $verifiedId;
				$categoryExists = true;
				if (isset($this->logger)) {
					$this->logger->debug('Using ACTUAL category_id from database for "' . $categoryName . '": ' . $categoryId);
				}
			} else {
				// Category exists but has no valid ID - this shouldn't happen
				if (isset($this->logger)) {
					$this->logger->warning('Category "' . $categoryName . '" found but has no valid category_id. Category data: ' . json_encode($verifiedCategory));
				}
				$this->setAPIResponse('error', 'Category "' . $categoryName . '" found but has no valid category_id', 500);
				return false;
			}
		} else {
			// Category doesn't exist - try to create it now if we haven't already
			if (!$categoryExists && $importType === 'regular') {
				$categoryData = array(
					'category' => $categoryName,
					'image' => 'fontawesome::folder'
				);
				
				$this->setAPIResponse(null, null);
				$result = $this->addCategory($categoryData);
				if ($result) {
					// Query again to get the newly created category
					$response = array(
						array(
							'function' => 'fetch',
							'query' => array(
								'SELECT `id`, `category_id`, `category` FROM `categories` WHERE `category` = ?',
								$categoryName
							),
							'key' => 'category'
						)
					);
					$verifyResult = $this->processQueries($response);
					if (isset($verifyResult['category']) && is_array($verifyResult['category'])) {
						$verifiedCategory = $verifyResult['category'];
						$verifiedId = isset($verifiedCategory['category_id']) ? (int)$verifiedCategory['category_id'] : null;
						if ($verifiedId !== null) {
							$categoryId = $verifiedId;
							$categoryExists = true;
							if (isset($this->logger)) {
								$this->logger->debug('Created category "' . $categoryName . '" with category_id: ' . $categoryId);
							}
						} else {
							if (isset($this->logger)) {
								$this->logger->warning('Category "' . $categoryName . '" was created but has no category_id. Category data: ' . json_encode($verifiedCategory));
							}
						}
					}
				}
			}
			
			// If we still don't have a category, return an error
			if (!$categoryId) {
				if (isset($this->logger)) {
					$this->logger->warning('Category "' . $categoryName . '" not found in database and could not be created');
				}
				$this->setAPIResponse('error', 'Category "' . $categoryName . '" not found in database and could not be created', 500);
				return false;
			}
		}
		
		// FINAL CHECK: One more time, query the database to get the ACTUAL category_id
		// This ensures we're using the real value from the database, not any cached or calculated value
		// This MUST happen right before we use the category_id to ensure accuracy
		// Use the same query format that we know works (same as the verification query above)
		$finalCheckResponse = array(
			array(
				'function' => 'fetch',
				'query' => array(
					'SELECT `id`, `category_id`, `category` FROM `categories` WHERE `category` = ?',
					$categoryName
				),
				'key' => 'finalCategoryCheck'
			)
		);
		$finalCheckResult = $this->processQueries($finalCheckResponse);
		
		// Debug: Log what we got from the query
		if (isset($this->logger)) {
			$this->logger->debug('Final check query result: ' . json_encode($finalCheckResult));
		}
		
		// processQueries returns the result directly when there's only one query
		// So $finalCheckResult is the actual fetch result (array or false)
		if ($finalCheckResult && is_array($finalCheckResult)) {
			$finalCategoryId = isset($finalCheckResult['category_id']) ? (int)$finalCheckResult['category_id'] : null;
			
			if ($finalCategoryId !== null) {
				// CRITICAL: Override any previous category_id with the actual database value
				$oldCategoryId = $categoryId;
				$categoryId = $finalCategoryId;
				if (isset($this->logger)) {
					$this->logger->debug('FINAL category_id for "' . $categoryName . '" from database: ' . $categoryId . ' (was: ' . $oldCategoryId . ')');
				}
			} else {
				if (isset($this->logger)) {
					$this->logger->warning('Could not get final category_id for "' . $categoryName . '". Result: ' . json_encode($finalCheckResult));
				}
				// If we can't get the category_id, we should fail
				$this->setAPIResponse('error', 'Could not retrieve category_id for category "' . $categoryName . '"', 500);
				return false;
			}
		} else {
			// Category not found - this is a critical error, we should fail
			if (isset($this->logger)) {
				$this->logger->warning('Final check query returned no result for category "' . $categoryName . '". Result: ' . json_encode($finalCheckResult));
			}
			$this->setAPIResponse('error', 'Category "' . $categoryName . '" not found in database during final verification', 500);
			return false;
		}
		
		// Log the category ID we're using
		if (isset($this->logger)) {
			$this->logger->debug('Importing tab group "' . $categoryName . '" with category_id: ' . $categoryId . ' (final verified value)');
		}
		
		$imported = 0;
		$skipped = 0;
		$errors = array();
		
		// Track names to handle duplicates after truncation
		$usedNames = array();
		
		// Initialize Bookmark object if needed for bookmark tabs
		$Bookmark = null;
		if ($importType === 'bookmark') {
			if (!class_exists('Bookmark')) {
				$this->setAPIResponse('error', 'Bookmark plugin class not found', 500);
				return false;
			}
			
			try {
				$Bookmark = new Bookmark();
			} catch (Exception $e) {
				$this->setAPIResponse('error', 'Failed to instantiate Bookmark class: ' . $e->getMessage(), 500);
				return false;
			}
		}
		
		// Import tabs
		foreach ($tabs as $tab) {
			// Extract tab data
			$tabUrl = isset($tab['url']) ? $tab['url'] : (isset($tab['URL']) ? $tab['URL'] : '');
			$tabName = isset($tab['name']) ? $tab['name'] : (isset($tab['title']) ? $tab['title'] : (isset($tab['Title']) ? $tab['Title'] : 'Untitled'));
			$tabIcon = isset($tab['icon']) ? $tab['icon'] : (isset($tab['favIconUrl']) ? $tab['favIconUrl'] : '');
			
			// Skip empty URLs
			if (empty($tabUrl) || trim($tabUrl) === '') {
				$errors[] = 'Empty URL for: ' . $tabName;
				continue;
			}
			
			// Truncate name (max 45 characters)
			$bookmarkName = mb_substr($tabName, 0, 45, 'UTF-8');
			
			// Handle duplicate names after truncation
			$originalName = $bookmarkName;
			$counter = 1;
			while (isset($usedNames[$bookmarkName])) {
				$suffix = ' (' . $counter . ')';
				$maxLength = 45 - mb_strlen($suffix, 'UTF-8');
				$bookmarkName = mb_substr($originalName, 0, $maxLength, 'UTF-8') . $suffix;
				$counter++;
			}
			$usedNames[$bookmarkName] = true;
			
			// Validate and truncate URL if needed
			$bookmarkUrl = $tabUrl;
			if (strlen($bookmarkUrl) > 500) {
				$parsedUrl = parse_url($bookmarkUrl);
				if ($parsedUrl && isset($parsedUrl['scheme']) && isset($parsedUrl['host'])) {
					$baseUrl = $parsedUrl['scheme'] . '://' . $parsedUrl['host'] . (isset($parsedUrl['path']) ? $parsedUrl['path'] : '');
					if (strlen($baseUrl) <= 500) {
						$bookmarkUrl = $baseUrl;
					} else {
						$bookmarkUrl = mb_substr($bookmarkUrl, 0, 500, 'UTF-8');
					}
				} else {
					$bookmarkUrl = mb_substr($bookmarkUrl, 0, 500, 'UTF-8');
				}
			}
			
			// Basic URL validation
			if (!preg_match('/^https?:\/\/.+/i', $bookmarkUrl)) {
				$errors[] = 'Invalid URL format for: ' . $bookmarkName . ' (' . mb_substr($bookmarkUrl, 0, 50) . '...)';
				continue;
			}
			
			// Check if tab already exists
			$exists = false;
			
			if ($importType === 'bookmark') {
				// Check bookmark tabs
				$nameTaken = false;
				if (method_exists($Bookmark, '_isBookmarkTabNameTaken')) {
					$existing = $Bookmark->_isBookmarkTabNameTaken($bookmarkName);
					if (!empty($existing)) {
						$nameTaken = true;
						// Check if URL matches
						foreach ($existing as $existingTab) {
							if (isset($existingTab['url'])) {
								$existingUrl = $existingTab['url'];
								if ($existingUrl === $bookmarkUrl || 
									(strlen($existingUrl) > 500 && mb_substr($existingUrl, 0, 500) === $bookmarkUrl) ||
									(strlen($bookmarkUrl) > 500 && $existingUrl === mb_substr($bookmarkUrl, 0, 500))) {
									$exists = true;
									$skipped++;
									break;
								}
							}
						}
						// If name is taken but URL doesn't match, skip it
						if (!$exists && $nameTaken) {
							$exists = true;
							$skipped++;
						}
					}
				}
			} else {
				// Check regular tabs
				if ($this->isTabNameTaken($bookmarkName)) {
					$exists = true;
					$skipped++;
				}
			}
			
			if (!$exists) {
				if ($importType === 'bookmark') {
					// Generate default colors for bookmark tabs
					$backgroundColors = array('#3498db', '#2ecc71', '#e74c3c', '#f39c12', '#9b59b6', '#1abc9c', '#34495e');
					$backgroundColor = $backgroundColors[array_rand($backgroundColors)];
					$textColor = '#ffffff';
					
					// Try to get favicon or use default icon
					$image = 'fontawesome::book';
					if (!empty($tabIcon)) {
						$image = 'url::' . $tabIcon;
					}
					
					$tabData = array(
						'name' => $bookmarkName,
						'url' => $bookmarkUrl,
						'category_id' => $categoryId,
						'group_id' => $groupId,
						'image' => $image,
						'background_color' => $backgroundColor,
						'text_color' => $textColor,
						'enabled' => 1
					);
					
					if (method_exists($Bookmark, '_addTab')) {
						// Clear any previous API response
						$Bookmark->setAPIResponse(null, null);
						
						$result = $Bookmark->_addTab($tabData);
						
						if ($result) {
							$imported++;
						} else {
							$errorMsg = 'Failed to import: ' . $bookmarkName;
							$errorDetails = array();
							
							if (isset($GLOBALS['api']['response']['message'])) {
								$errorDetails[] = $GLOBALS['api']['response']['message'];
							}
							
							if (!empty($errorDetails)) {
								$errorMsg .= ' - ' . implode('; ', $errorDetails);
							} else {
								$errorMsg .= ' - Unknown error (check logs)';
							}
							
							$errors[] = $errorMsg;
							
							if (isset($this->logger)) {
								$this->logger->warning('Failed to import bookmark tab: ' . $bookmarkName . ' | URL: ' . mb_substr($tabUrl, 0, 100));
							}
						}
					} else {
						$errors[] = 'Bookmark plugin method not available';
						break;
					}
				} else {
					// Regular tabs
					// Ensure category_id is set and is a valid integer
					if (!$categoryId || !is_numeric($categoryId)) {
						if (isset($this->logger)) {
							$this->logger->warning('Invalid category ID when adding tab: ' . $bookmarkName . ' | Category ID: ' . var_export($categoryId, true));
						}
						$errors[] = 'Invalid category ID for: ' . $bookmarkName;
						continue;
					}
					
					$categoryId = (int)$categoryId;
					
					// Try to get favicon or use default icon
					$image = 'fontawesome::globe';
					if (!empty($tabIcon)) {
						$image = 'url::' . $tabIcon;
					}
					
					// Double-check category_id is still valid at this point
					// Note: category_id can be 0 for "Unsorted", but for regular categories it should be > 0
					if (!is_numeric($categoryId) || $categoryId < 0) {
						if (isset($this->logger)) {
							$this->logger->warning('Category ID is invalid when adding tab: ' . $bookmarkName . ' | Category ID: ' . var_export($categoryId, true));
						}
						$errors[] = 'Invalid category ID for: ' . $bookmarkName . ' (ID: ' . var_export($categoryId, true) . ')';
						continue;
					}
					
					// Log the category_id we're about to use
					if (isset($this->logger)) {
						$this->logger->debug('About to add tab "' . $bookmarkName . '" with category_id: ' . $categoryId);
					}
					
					$tabData = array(
						'name' => $bookmarkName,
						'url' => $bookmarkUrl,
						'category_id' => (int)$categoryId, // Ensure it's an integer - this MUST be set before addTab
						'group_id' => $groupId ? (int)$groupId : null,
						'image' => $image,
						'enabled' => 1,
						'type' => (int)$tabType // Use selected tab type (0=Organizr, 1=iFrame, 2=New Window)
					);
					
					// Log the category ID being used
					if (isset($this->logger)) {
						$this->logger->debug('Adding tab with category_id: ' . $categoryId . ' for tab: ' . $bookmarkName . ' | Tab data: ' . json_encode($tabData));
					}
					
					// Clear any previous API response
					$this->setAPIResponse(null, null);
					
					// IMPORTANT: addTab uses ?? operator which will use default if category_id is null/empty
					// We need to ensure category_id is explicitly set and not filtered out
					$result = $this->addTab($tabData);
					
					// Log what was actually passed to addTab
					if (isset($this->logger)) {
						$this->logger->debug('After addTab call for: ' . $bookmarkName . ' | Result: ' . var_export($result, true));
					}
					
					// After addTab, verify the category_id was preserved
					// The checkKeys method might have filtered it out
					if ($result) {
						// Small delay to ensure the insert is committed
						usleep(50000); // 50ms
						
						// Check what was actually inserted
						$response = array(
							array(
								'function' => 'fetch',
								'query' => array(
									'SELECT `id`, `category_id`, `name` FROM `tabs` WHERE `name` = ? ORDER BY `id` DESC LIMIT 1',
									$bookmarkName
								),
								'key' => 'tab'
							)
						);
						$verifyResult = $this->processQueries($response);
						if (isset($verifyResult['tab']) && is_array($verifyResult['tab'])) {
							$createdTab = $verifyResult['tab'];
							$createdCategoryId = isset($createdTab['category_id']) ? (int)$createdTab['category_id'] : null;
							$tabId = isset($createdTab['id']) ? (int)$createdTab['id'] : null;
							if ($createdCategoryId !== (int)$categoryId) {
								if (isset($this->logger)) {
									$this->logger->warning('Tab created with wrong category_id. Expected: ' . $categoryId . ', Got: ' . $createdCategoryId . ' for tab: ' . $bookmarkName . '. Updating...');
								}
								// Get the tab ID first (we already have it from the query above)
								if (!$tabId) {
									// Try to get it from the query result
									$tabIdResponse = array(
										array(
											'function' => 'fetchSingle',
											'query' => array(
												'SELECT `id` FROM `tabs` WHERE `name` = ? ORDER BY `id` DESC LIMIT 1',
												$bookmarkName
											),
											'key' => 'tabId'
										)
									);
									$tabIdResult = $this->processQueries($tabIdResponse);
									$tabId = isset($tabIdResult['tabId']) ? (int)$tabIdResult['tabId'] : null;
								}
								
								if ($tabId) {
									// Update the tab with the correct category_id using the tab ID
									$updateResponse = array(
										array(
											'function' => 'query',
											'query' => array(
												'UPDATE `tabs` SET `category_id` = ? WHERE `id` = ?',
												(int)$categoryId,
												$tabId
											),
											'key' => 'update'
										)
									);
									$updateResult = $this->processQueries($updateResponse);
									if (isset($this->logger)) {
										$this->logger->debug('Updated tab ID ' . $tabId . ' with category_id: ' . $categoryId . ' | Update result: ' . var_export($updateResult, true));
									}
									
									// Verify the update worked
									$verifyUpdateResponse = array(
										array(
											'function' => 'fetch',
											'query' => array(
												'SELECT `category_id` FROM `tabs` WHERE `id` = ?',
												$tabId
											),
											'key' => 'updatedTab'
										)
									);
									$verifyUpdateResult = $this->processQueries($verifyUpdateResponse);
									if (isset($verifyUpdateResult['updatedTab']) && is_array($verifyUpdateResult['updatedTab'])) {
										$updatedCategoryId = isset($verifyUpdateResult['updatedTab']['category_id']) ? (int)$verifyUpdateResult['updatedTab']['category_id'] : null;
										if (isset($this->logger)) {
											$this->logger->debug('After update, tab ID ' . $tabId . ' now has category_id: ' . $updatedCategoryId);
										}
									}
								} else {
									if (isset($this->logger)) {
										$this->logger->warning('Could not get tab ID to update category_id for tab: ' . $bookmarkName);
									}
								}
							} else {
								if (isset($this->logger)) {
									$this->logger->debug('Tab created with correct category_id: ' . $categoryId . ' for tab: ' . $bookmarkName);
								}
							}
						}
					}
					
					if ($result) {
						$imported++;
					} else {
						$errorMsg = 'Failed to import: ' . $bookmarkName;
						$errorDetails = array();
						
						if (isset($GLOBALS['api']['response']['message'])) {
							$errorDetails[] = $GLOBALS['api']['response']['message'];
						}
						
						if (!empty($errorDetails)) {
							$errorMsg .= ' - ' . implode('; ', $errorDetails);
						} else {
							$errorMsg .= ' - Unknown error (check logs)';
						}
						
						$errors[] = $errorMsg;
						
						if (isset($this->logger)) {
							$this->logger->warning('Failed to import regular tab: ' . $bookmarkName . ' | URL: ' . mb_substr($tabUrl, 0, 100));
						}
					}
				}
			}
		}
		
		// Final verification: Query the database to see what was actually created
		if ($importType === 'regular' && $imported > 0) {
			$verifyResponse = array(
				array(
					'function' => 'fetchAll',
					'query' => array(
						'SELECT `id`, `name`, `category_id` FROM `tabs` WHERE `category_id` = ? ORDER BY `id` DESC LIMIT ?',
						(int)$categoryId,
						$imported + 5 // Get a few extra to be safe
					),
					'key' => 'tabsInCategory'
				),
				array(
					'function' => 'fetch',
					'query' => array(
						'SELECT `id`, `category_id`, `category` FROM `categories` WHERE `category` = ?',
						$categoryName
					),
					'key' => 'finalCategory'
				)
			);
			$finalVerify = $this->processQueries($verifyResponse);
			
			if (isset($this->logger)) {
				$tabsInCategory = isset($finalVerify['tabsInCategory']) ? $finalVerify['tabsInCategory'] : array();
				$finalCategory = isset($finalVerify['finalCategory']) ? $finalVerify['finalCategory'] : null;
				$finalCategoryId = isset($finalCategory['category_id']) ? (int)$finalCategory['category_id'] : null;
				
				$this->logger->debug('Final verification for category "' . $categoryName . '":');
				$this->logger->debug('  - Expected category_id: ' . $categoryId);
				$this->logger->debug('  - Actual category_id in DB: ' . ($finalCategoryId !== null ? $finalCategoryId : 'NULL'));
				$this->logger->debug('  - Tabs found with this category_id: ' . count($tabsInCategory));
				
				if (count($tabsInCategory) > 0) {
					$tabNames = array();
					foreach ($tabsInCategory as $tab) {
						$tabNames[] = (isset($tab['name']) ? $tab['name'] : 'unnamed') . ' (category_id: ' . (isset($tab['category_id']) ? $tab['category_id'] : 'NULL') . ')';
					}
					$this->logger->debug('  - Tab names: ' . implode(', ', array_slice($tabNames, 0, 10)));
				}
				
				if ($finalCategoryId !== (int)$categoryId) {
					$this->logger->warning('Category ID mismatch! Expected: ' . $categoryId . ', Found in DB: ' . ($finalCategoryId !== null ? $finalCategoryId : 'NULL'));
				}
				
				if (count($tabsInCategory) !== $imported) {
					$this->logger->warning('Tab count mismatch! Expected: ' . $imported . ', Found in DB: ' . count($tabsInCategory));
				}
			}
		}
		
		// Prepare return data
		$returnData = array(
			'categoryName' => $categoryName,
			'categoryId' => $categoryId,
			'imported' => $imported,
			'skipped' => $skipped,
			'errors' => $errors,
			'total' => count($tabs)
		);
		
		// Add verification data for debugging
		if ($importType === 'regular' && $imported > 0) {
			$verifyResponse = array(
				array(
					'function' => 'fetchAll',
					'query' => array(
						'SELECT `id`, `name`, `category_id` FROM `tabs` WHERE `category_id` = ? ORDER BY `id` DESC LIMIT ?',
						(int)$categoryId,
						$imported + 5
					),
					'key' => 'tabsInCategory'
				),
				array(
					'function' => 'fetch',
					'query' => array(
						'SELECT `id`, `category_id`, `category` FROM `categories` WHERE `category` = ?',
						$categoryName
					),
					'key' => 'finalCategory'
				)
			);
			$finalVerify = $this->processQueries($verifyResponse);
			
			$tabsInCategory = isset($finalVerify['tabsInCategory']) ? $finalVerify['tabsInCategory'] : array();
			$finalCategory = isset($finalVerify['finalCategory']) ? $finalVerify['finalCategory'] : null;
			$finalCategoryId = isset($finalCategory['category_id']) ? (int)$finalCategory['category_id'] : null;
			
			$returnData['verification'] = array(
				'expectedCategoryId' => $categoryId,
				'actualCategoryId' => $finalCategoryId,
				'tabsFound' => count($tabsInCategory),
				'tabNames' => array_map(function($tab) {
					return array(
						'name' => isset($tab['name']) ? $tab['name'] : 'unnamed',
						'category_id' => isset($tab['category_id']) ? $tab['category_id'] : null
					);
				}, array_slice($tabsInCategory, 0, 10))
			);
		}
		
		return $returnData;
	}
}

