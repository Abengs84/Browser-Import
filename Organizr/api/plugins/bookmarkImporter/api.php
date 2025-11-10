<?php
// Settings endpoint
$app->get('/plugins/bookmarkimporter/settings', function ($request, $response, $args) {
	$BookmarkImporter = new BookmarkImporter();
	if ($BookmarkImporter->checkRoute($request)) {
		if ($BookmarkImporter->qualifyRequest(1, true)) {
			$GLOBALS['api']['response']['data'] = $BookmarkImporter->_bookmarkImporterGetSettings();
		}
	}
	$response->getBody()->write(jsonE($GLOBALS['api']));
	return $response
		->withHeader('Content-Type', 'application/json;charset=UTF-8')
		->withStatus($GLOBALS['responseCode']);
});

// Get bookmark categories for dropdown
$app->get('/plugins/bookmarkimporter/categories', function ($request, $response, $args) {
	$BookmarkImporter = new BookmarkImporter();
	if ($BookmarkImporter->checkRoute($request)) {
		if ($BookmarkImporter->qualifyRequest(1, true)) {
			$categories = array();
			try {
				// Check if Bookmark plugin is enabled and database is available
				if (isset($BookmarkImporter->config['BOOKMARK-enabled']) && $BookmarkImporter->config['BOOKMARK-enabled']) {
					if ($BookmarkImporter->hasDB()) {
						// Query database directly for categories
						$categories = $BookmarkImporter->_getBookmarkCategoriesFromDB();
					}
				}
			} catch (Exception $e) {
				// Silently fail and return empty array
				$categories = array();
			} catch (Error $e) {
				// Silently fail and return empty array
				$categories = array();
			}
			$GLOBALS['api']['response']['data'] = $categories;
		}
	}
	$response->getBody()->write(jsonE($GLOBALS['api']));
	return $response
		->withHeader('Content-Type', 'application/json;charset=UTF-8')
		->withStatus($GLOBALS['responseCode']);
});

// Get regular categories for dropdown (for regular tabs, not bookmark tabs)
$app->get('/plugins/bookmarkimporter/regular-categories', function ($request, $response, $args) {
	$BookmarkImporter = new BookmarkImporter();
	if ($BookmarkImporter->checkRoute($request)) {
		if ($BookmarkImporter->qualifyRequest(1, true)) {
			$categories = array();
			try {
				if ($BookmarkImporter->hasDB()) {
					// Query database directly for regular categories
					$categories = $BookmarkImporter->_getRegularCategoriesFromDB();
				}
			} catch (Exception $e) {
				// Silently fail and return empty array
				$categories = array();
			} catch (Error $e) {
				// Silently fail and return empty array
				$categories = array();
			}
			$GLOBALS['api']['response']['data'] = $categories;
		}
	}
	$response->getBody()->write(jsonE($GLOBALS['api']));
	return $response
		->withHeader('Content-Type', 'application/json;charset=UTF-8')
		->withStatus($GLOBALS['responseCode']);
});

// Import bookmarks endpoint
$app->post('/plugins/bookmarkimporter/import', function ($request, $response, $args) {
	$BookmarkImporter = new BookmarkImporter();
	
	if ($BookmarkImporter->checkRoute($request)) {
		if ($BookmarkImporter->qualifyRequest(1, true)) {
			try {
				// Check if plugin and bookmark plugin are enabled
				if (!isset($BookmarkImporter->config['BOOKMARKIMPORTER-enabled']) || !$BookmarkImporter->config['BOOKMARKIMPORTER-enabled']) {
					$BookmarkImporter->setAPIResponse('error', 'Bookmark Importer plugin is not enabled', 400);
				} elseif (!$BookmarkImporter->hasDB()) {
					$BookmarkImporter->setAPIResponse('error', 'Database not available', 500);
				} else {
					$data = $BookmarkImporter->apiData($request);
					
					if (!isset($data['fileContent']) || empty($data['fileContent'])) {
						$BookmarkImporter->setAPIResponse('error', 'No file content provided', 400);
					} else {
						$fileContent = $data['fileContent'];
						$fileType = isset($data['fileType']) ? $data['fileType'] : 'auto';
						$categoryId = isset($data['categoryId']) && !empty($data['categoryId']) ? (int)$data['categoryId'] : null;
						$groupId = isset($data['groupId']) && !empty($data['groupId']) ? (int)$data['groupId'] : null;
						$importType = isset($data['importType']) && in_array($data['importType'], ['bookmark', 'regular']) ? $data['importType'] : 'bookmark';
						$tabType = isset($data['tabType']) ? (int)$data['tabType'] : 1; // Default to iFrame (1)
						
						// Only check for bookmark plugin if importing as bookmark tabs
						if ($importType === 'bookmark' && (!isset($BookmarkImporter->config['BOOKMARK-enabled']) || !$BookmarkImporter->config['BOOKMARK-enabled'])) {
							$BookmarkImporter->setAPIResponse('error', 'Bookmark plugin must be enabled to import bookmark tabs', 400);
						} else {
							// Process the bookmark file
							$bookmarks = $BookmarkImporter->_processBookmarkFile($fileContent, $fileType);
							
							if (empty($bookmarks)) {
								$BookmarkImporter->setAPIResponse('error', 'No bookmarks found in file or file format not supported', 400);
							} else {
								// Import the bookmarks
								$result = $BookmarkImporter->_importBookmarks($bookmarks, $categoryId, $groupId, $importType, $tabType);
								
								if ($result !== false) {
									$GLOBALS['api']['response']['data'] = $result;
									$BookmarkImporter->setAPIResponse('success', 'Bookmarks imported successfully', 200);
								} else {
									$BookmarkImporter->setAPIResponse('error', 'Import failed. Check logs for details.', 500);
								}
							}
						}
					}
				}
			} catch (Exception $e) {
				$BookmarkImporter->setAPIResponse('error', 'Error during import: ' . $e->getMessage(), 500);
			} catch (Error $e) {
				$BookmarkImporter->setAPIResponse('error', 'Fatal error during import: ' . $e->getMessage(), 500);
			}
		}
	}
	$response->getBody()->write(jsonE($GLOBALS['api']));
	return $response
		->withHeader('Content-Type', 'application/json;charset=UTF-8')
		->withStatus($GLOBALS['responseCode']);
});

// Import tab group endpoint
$app->post('/plugins/bookmarkimporter/import-tabgroup', function ($request, $response, $args) {
	$BookmarkImporter = new BookmarkImporter();
	
	if ($BookmarkImporter->checkRoute($request)) {
		if ($BookmarkImporter->qualifyRequest(1, true)) {
			try {
				// Check if plugin is enabled
				if (!isset($BookmarkImporter->config['BOOKMARKIMPORTER-enabled']) || !$BookmarkImporter->config['BOOKMARKIMPORTER-enabled']) {
					$BookmarkImporter->setAPIResponse('error', 'Bookmark Importer plugin is not enabled', 400);
				} elseif (!$BookmarkImporter->hasDB()) {
					$BookmarkImporter->setAPIResponse('error', 'Database not available', 500);
				} else {
					$data = $BookmarkImporter->apiData($request);
					
					if (!isset($data['groupName']) || empty($data['groupName'])) {
						$BookmarkImporter->setAPIResponse('error', 'Tab group name is required', 400);
					} elseif (!isset($data['tabs']) || !is_array($data['tabs']) || empty($data['tabs'])) {
						$BookmarkImporter->setAPIResponse('error', 'No tabs provided in tab group', 400);
					} else {
						$groupName = $data['groupName'];
						$tabs = $data['tabs'];
						$groupId = isset($data['groupId']) && !empty($data['groupId']) ? (int)$data['groupId'] : null;
						$importType = isset($data['importType']) && in_array($data['importType'], ['bookmark', 'regular']) ? $data['importType'] : 'bookmark';
						$tabType = isset($data['tabType']) ? (int)$data['tabType'] : 1; // Default to iFrame (1)
						
						// Only check for bookmark plugin if importing as bookmark tabs
						if ($importType === 'bookmark' && (!isset($BookmarkImporter->config['BOOKMARK-enabled']) || !$BookmarkImporter->config['BOOKMARK-enabled'])) {
							$BookmarkImporter->setAPIResponse('error', 'Bookmark plugin must be enabled to import bookmark tabs', 400);
						} else {
						
							// Import the tab group
							$result = $BookmarkImporter->_importTabGroup($groupName, $tabs, $groupId, $importType, $tabType);
							
							if ($result !== false) {
								$GLOBALS['api']['response']['data'] = $result;
								$BookmarkImporter->setAPIResponse('success', 'Tab group imported successfully', 200);
							} else {
								// Preserve the error message from _importTabGroup if it was set
								$errorMessage = 'Import failed. Check logs for details.';
								if (isset($GLOBALS['api']['response']['message']) && !empty($GLOBALS['api']['response']['message'])) {
									$errorMessage = $GLOBALS['api']['response']['message'];
								}
								$BookmarkImporter->setAPIResponse('error', $errorMessage, 500);
							}
						}
					}
				}
			} catch (Exception $e) {
				$BookmarkImporter->setAPIResponse('error', 'Error during import: ' . $e->getMessage(), 500);
			} catch (Error $e) {
				$BookmarkImporter->setAPIResponse('error', 'Fatal error during import: ' . $e->getMessage(), 500);
			}
		}
	}
	$response->getBody()->write(jsonE($GLOBALS['api']));
	return $response
		->withHeader('Content-Type', 'application/json;charset=UTF-8')
		->withStatus($GLOBALS['responseCode']);
});

// Clear all bookmarks endpoint
$app->delete('/plugins/bookmarkimporter/clear', function ($request, $response, $args) {
	$BookmarkImporter = new BookmarkImporter();
	
	if ($BookmarkImporter->checkRoute($request)) {
		if ($BookmarkImporter->qualifyRequest(1, true)) {
			try {
				// Check if plugin and bookmark plugin are enabled
				if (!isset($BookmarkImporter->config['BOOKMARKIMPORTER-enabled']) || !$BookmarkImporter->config['BOOKMARKIMPORTER-enabled']) {
					$BookmarkImporter->setAPIResponse('error', 'Bookmark Importer plugin is not enabled', 400);
				} elseif (!$BookmarkImporter->hasDB()) {
					$BookmarkImporter->setAPIResponse('error', 'Database not available', 500);
				} elseif (!isset($BookmarkImporter->config['BOOKMARK-enabled']) || !$BookmarkImporter->config['BOOKMARK-enabled']) {
					$BookmarkImporter->setAPIResponse('error', 'Bookmark plugin must be enabled first', 400);
				} else {
					// Clear all bookmarks
					$result = $BookmarkImporter->_clearAllBookmarks();
					
					if ($result !== false) {
						$GLOBALS['api']['response']['data'] = array('deleted' => $result);
						$BookmarkImporter->setAPIResponse('success', 'All bookmarks have been cleared', 200);
					} else {
						$BookmarkImporter->setAPIResponse('error', 'Failed to clear bookmarks. Check logs for details.', 500);
					}
				}
			} catch (Exception $e) {
				$BookmarkImporter->setAPIResponse('error', 'Error during clear: ' . $e->getMessage(), 500);
			} catch (Error $e) {
				$BookmarkImporter->setAPIResponse('error', 'Fatal error during clear: ' . $e->getMessage(), 500);
			}
		}
	}
	$response->getBody()->write(jsonE($GLOBALS['api']));
	return $response
		->withHeader('Content-Type', 'application/json;charset=UTF-8')
		->withStatus($GLOBALS['responseCode']);
});

