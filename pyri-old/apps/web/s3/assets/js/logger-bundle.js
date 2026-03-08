(function (global, factory) {
	typeof exports === 'object' && typeof module !== 'undefined' ? factory(exports) :
	typeof define === 'function' && define.amd ? define(['exports'], factory) :
	(global = typeof globalThis !== 'undefined' ? globalThis : global || self, factory(global.Logger = {}));
})(this, (function (exports) { 'use strict';

	function getDefaultExportFromCjs (x) {
		return x && x.__esModule && Object.prototype.hasOwnProperty.call(x, 'default') ? x['default'] : x;
	}

	var loglevel$1 = {exports: {}};

	/*
	* loglevel - https://github.com/pimterry/loglevel
	*
	* Copyright (c) 2013 Tim Perry
	* Licensed under the MIT license.
	*/
	var loglevel = loglevel$1.exports;

	var hasRequiredLoglevel;

	function requireLoglevel () {
		if (hasRequiredLoglevel) return loglevel$1.exports;
		hasRequiredLoglevel = 1;
		(function (module) {
			(function (root, definition) {
			    if (module.exports) {
			        module.exports = definition();
			    } else {
			        root.log = definition();
			    }
			}(loglevel, function () {

			    // Slightly dubious tricks to cut down minimized file size
			    var noop = function() {};
			    var undefinedType = "undefined";
			    var isIE = (typeof window !== undefinedType) && (typeof window.navigator !== undefinedType) && (
			        /Trident\/|MSIE /.test(window.navigator.userAgent)
			    );

			    var logMethods = [
			        "trace",
			        "debug",
			        "info",
			        "warn",
			        "error"
			    ];

			    var _loggersByName = {};
			    var defaultLogger = null;

			    // Cross-browser bind equivalent that works at least back to IE6
			    function bindMethod(obj, methodName) {
			        var method = obj[methodName];
			        if (typeof method.bind === 'function') {
			            return method.bind(obj);
			        } else {
			            try {
			                return Function.prototype.bind.call(method, obj);
			            } catch (e) {
			                // Missing bind shim or IE8 + Modernizr, fallback to wrapping
			                return function() {
			                    return Function.prototype.apply.apply(method, [obj, arguments]);
			                };
			            }
			        }
			    }

			    // Trace() doesn't print the message in IE, so for that case we need to wrap it
			    function traceForIE() {
			        if (console.log) {
			            if (console.log.apply) {
			                console.log.apply(console, arguments);
			            } else {
			                // In old IE, native console methods themselves don't have apply().
			                Function.prototype.apply.apply(console.log, [console, arguments]);
			            }
			        }
			        if (console.trace) console.trace();
			    }

			    // Build the best logging method possible for this env
			    // Wherever possible we want to bind, not wrap, to preserve stack traces
			    function realMethod(methodName) {
			        if (methodName === 'debug') {
			            methodName = 'log';
			        }

			        if (typeof console === undefinedType) {
			            return false; // No method possible, for now - fixed later by enableLoggingWhenConsoleArrives
			        } else if (methodName === 'trace' && isIE) {
			            return traceForIE;
			        } else if (console[methodName] !== undefined) {
			            return bindMethod(console, methodName);
			        } else if (console.log !== undefined) {
			            return bindMethod(console, 'log');
			        } else {
			            return noop;
			        }
			    }

			    // These private functions always need `this` to be set properly

			    function replaceLoggingMethods() {
			        /*jshint validthis:true */
			        var level = this.getLevel();

			        // Replace the actual methods.
			        for (var i = 0; i < logMethods.length; i++) {
			            var methodName = logMethods[i];
			            this[methodName] = (i < level) ?
			                noop :
			                this.methodFactory(methodName, level, this.name);
			        }

			        // Define log.log as an alias for log.debug
			        this.log = this.debug;

			        // Return any important warnings.
			        if (typeof console === undefinedType && level < this.levels.SILENT) {
			            return "No console available for logging";
			        }
			    }

			    // In old IE versions, the console isn't present until you first open it.
			    // We build realMethod() replacements here that regenerate logging methods
			    function enableLoggingWhenConsoleArrives(methodName) {
			        return function () {
			            if (typeof console !== undefinedType) {
			                replaceLoggingMethods.call(this);
			                this[methodName].apply(this, arguments);
			            }
			        };
			    }

			    // By default, we use closely bound real methods wherever possible, and
			    // otherwise we wait for a console to appear, and then try again.
			    function defaultMethodFactory(methodName, _level, _loggerName) {
			        /*jshint validthis:true */
			        return realMethod(methodName) ||
			               enableLoggingWhenConsoleArrives.apply(this, arguments);
			    }

			    function Logger(name, factory) {
			      // Private instance variables.
			      var self = this;
			      /**
			       * The level inherited from a parent logger (or a global default). We
			       * cache this here rather than delegating to the parent so that it stays
			       * in sync with the actual logging methods that we have installed (the
			       * parent could change levels but we might not have rebuilt the loggers
			       * in this child yet).
			       * @type {number}
			       */
			      var inheritedLevel;
			      /**
			       * The default level for this logger, if any. If set, this overrides
			       * `inheritedLevel`.
			       * @type {number|null}
			       */
			      var defaultLevel;
			      /**
			       * A user-specific level for this logger. If set, this overrides
			       * `defaultLevel`.
			       * @type {number|null}
			       */
			      var userLevel;

			      var storageKey = "loglevel";
			      if (typeof name === "string") {
			        storageKey += ":" + name;
			      } else if (typeof name === "symbol") {
			        storageKey = undefined;
			      }

			      function persistLevelIfPossible(levelNum) {
			          var levelName = (logMethods[levelNum] || 'silent').toUpperCase();

			          if (typeof window === undefinedType || !storageKey) return;

			          // Use localStorage if available
			          try {
			              window.localStorage[storageKey] = levelName;
			              return;
			          } catch (ignore) {}

			          // Use session cookie as fallback
			          try {
			              window.document.cookie =
			                encodeURIComponent(storageKey) + "=" + levelName + ";";
			          } catch (ignore) {}
			      }

			      function getPersistedLevel() {
			          var storedLevel;

			          if (typeof window === undefinedType || !storageKey) return;

			          try {
			              storedLevel = window.localStorage[storageKey];
			          } catch (ignore) {}

			          // Fallback to cookies if local storage gives us nothing
			          if (typeof storedLevel === undefinedType) {
			              try {
			                  var cookie = window.document.cookie;
			                  var cookieName = encodeURIComponent(storageKey);
			                  var location = cookie.indexOf(cookieName + "=");
			                  if (location !== -1) {
			                      storedLevel = /^([^;]+)/.exec(
			                          cookie.slice(location + cookieName.length + 1)
			                      )[1];
			                  }
			              } catch (ignore) {}
			          }

			          // If the stored level is not valid, treat it as if nothing was stored.
			          if (self.levels[storedLevel] === undefined) {
			              storedLevel = undefined;
			          }

			          return storedLevel;
			      }

			      function clearPersistedLevel() {
			          if (typeof window === undefinedType || !storageKey) return;

			          // Use localStorage if available
			          try {
			              window.localStorage.removeItem(storageKey);
			          } catch (ignore) {}

			          // Use session cookie as fallback
			          try {
			              window.document.cookie =
			                encodeURIComponent(storageKey) + "=; expires=Thu, 01 Jan 1970 00:00:00 UTC";
			          } catch (ignore) {}
			      }

			      function normalizeLevel(input) {
			          var level = input;
			          if (typeof level === "string" && self.levels[level.toUpperCase()] !== undefined) {
			              level = self.levels[level.toUpperCase()];
			          }
			          if (typeof level === "number" && level >= 0 && level <= self.levels.SILENT) {
			              return level;
			          } else {
			              throw new TypeError("log.setLevel() called with invalid level: " + input);
			          }
			      }

			      /*
			       *
			       * Public logger API - see https://github.com/pimterry/loglevel for details
			       *
			       */

			      self.name = name;

			      self.levels = { "TRACE": 0, "DEBUG": 1, "INFO": 2, "WARN": 3,
			          "ERROR": 4, "SILENT": 5};

			      self.methodFactory = factory || defaultMethodFactory;

			      self.getLevel = function () {
			          if (userLevel != null) {
			            return userLevel;
			          } else if (defaultLevel != null) {
			            return defaultLevel;
			          } else {
			            return inheritedLevel;
			          }
			      };

			      self.setLevel = function (level, persist) {
			          userLevel = normalizeLevel(level);
			          if (persist !== false) {  // defaults to true
			              persistLevelIfPossible(userLevel);
			          }

			          // NOTE: in v2, this should call rebuild(), which updates children.
			          return replaceLoggingMethods.call(self);
			      };

			      self.setDefaultLevel = function (level) {
			          defaultLevel = normalizeLevel(level);
			          if (!getPersistedLevel()) {
			              self.setLevel(level, false);
			          }
			      };

			      self.resetLevel = function () {
			          userLevel = null;
			          clearPersistedLevel();
			          replaceLoggingMethods.call(self);
			      };

			      self.enableAll = function(persist) {
			          self.setLevel(self.levels.TRACE, persist);
			      };

			      self.disableAll = function(persist) {
			          self.setLevel(self.levels.SILENT, persist);
			      };

			      self.rebuild = function () {
			          if (defaultLogger !== self) {
			              inheritedLevel = normalizeLevel(defaultLogger.getLevel());
			          }
			          replaceLoggingMethods.call(self);

			          if (defaultLogger === self) {
			              for (var childName in _loggersByName) {
			                _loggersByName[childName].rebuild();
			              }
			          }
			      };

			      // Initialize all the internal levels.
			      inheritedLevel = normalizeLevel(
			          defaultLogger ? defaultLogger.getLevel() : "WARN"
			      );
			      var initialLevel = getPersistedLevel();
			      if (initialLevel != null) {
			          userLevel = normalizeLevel(initialLevel);
			      }
			      replaceLoggingMethods.call(self);
			    }

			    /*
			     *
			     * Top-level API
			     *
			     */

			    defaultLogger = new Logger();

			    defaultLogger.getLogger = function getLogger(name) {
			        if ((typeof name !== "symbol" && typeof name !== "string") || name === "") {
			            throw new TypeError("You must supply a name when creating a logger.");
			        }

			        var logger = _loggersByName[name];
			        if (!logger) {
			            logger = _loggersByName[name] = new Logger(
			                name,
			                defaultLogger.methodFactory
			            );
			        }
			        return logger;
			    };

			    // Grab the current global log variable in case of overwrite
			    var _log = (typeof window !== undefinedType) ? window.log : undefined;
			    defaultLogger.noConflict = function() {
			        if (typeof window !== undefinedType &&
			               window.log === defaultLogger) {
			            window.log = _log;
			        }

			        return defaultLogger;
			    };

			    defaultLogger.getLoggers = function getLoggers() {
			        return _loggersByName;
			    };

			    // ES6 default export, for compatibility
			    defaultLogger['default'] = defaultLogger;

			    return defaultLogger;
			})); 
		} (loglevel$1));
		return loglevel$1.exports;
	}

	var loglevelExports = requireLoglevel();
	var log = /*@__PURE__*/getDefaultExportFromCjs(loglevelExports);

	/**
	 * Logger - Environment-aware logging utility
	 * Uses loglevel library with automatic environment detection from backend API
	 *
	 * Usage:
	 *   import log from './logger.js';  // In ES modules
	 *   // OR use window.log globally    // In regular scripts
	 *
	 *   log.debug('Debug message');     // Development only
	 *   log.info('Info message');       // Development only
	 *   log.warn('Warning message');    // Development only
	 *   log.error('Error message');     // Always visible (production + development)
	 *
	 * Override log level via localStorage:
	 *   localStorage.setItem('loglevel', 'debug');  // Enable all logs
	 *   localStorage.setItem('loglevel', 'silent'); // Disable all logs
	 */


	/**
	 * Get log level based on environment
	 * @param {boolean} isProduction - Whether we're in production
	 * @returns {string} Log level name
	 */
	const getLogLevel = (isProduction) => {
	    // Check for localStorage override first (useful for debugging production)
	    if (typeof localStorage !== 'undefined') {
	        const storedLevel = localStorage.getItem('loglevel');
	        if (storedLevel) {
	            return storedLevel;
	        }
	    }

	    // In development: show all logs (debug level)
	    // In production: show only errors (error level)
	    return isProduction ? 'error' : 'debug';
	};

	/**
	 * Initialize logger with default settings
	 * Uses hostname check for initial fast setup
	 */
	const initLogger = () => {
	    // Quick initial check based on hostname (fast, no network)
	    const isLocalhost = typeof window !== 'undefined' && (
	        window.location.hostname === 'localhost' ||
	        window.location.hostname === '127.0.0.1'
	    );

	    // Set initial level (may be updated by backend config)
	    const initialLevel = getLogLevel(!isLocalhost);
	    log.setLevel(initialLevel);

	    log.debug(`[Logger] Initial level: ${initialLevel} (localhost: ${isLocalhost})`);
	};

	/**
	 * Update logger from backend environment config
	 * Called after fetching /api/environment-config
	 */
	const updateLoggerFromConfig = async () => {
	    try {
	        const response = await fetch('/api/environment-config');
	        if (!response.ok) {
	            log.warn('[Logger] Failed to fetch environment config:', response.status);
	            return;
	        }

	        const data = await response.json();
	        if (!data.success || !data.data) {
	            log.warn('[Logger] Invalid environment config response');
	            return;
	        }

	        const isProduction = data.data.computed?.isProduction ?? false;
	        const level = getLogLevel(isProduction);

	        log.setLevel(level);
	        log.debug(`[Logger] Updated from backend - level: ${level} (production: ${isProduction})`);

	        // Store environment info globally for other scripts
	        if (typeof window !== 'undefined') {
	            window.pyriEnvironment = {
	                isProduction: isProduction,
	                isDevelopment: data.data.computed?.isDevelopment ?? !isProduction,
	                isDebug: data.data.computed?.isDebug ?? false,
	                appEnv: data.data.APP_ENV || 'unknown'
	            };
	        }
	    } catch (error) {
	        log.warn('[Logger] Error fetching environment config:', error.message);
	    }
	};

	// Initialize immediately with hostname-based detection
	initLogger();

	// Update from backend config (async, non-blocking)
	if (typeof window !== 'undefined') {
	    updateLoggerFromConfig();
	}

	// Expose globally for non-module scripts
	if (typeof window !== 'undefined') {
	    window.log = log;
	}

	exports.default = log;
	exports.initLogger = initLogger;
	exports.log = log;
	exports.updateLoggerFromConfig = updateLoggerFromConfig;

	Object.defineProperty(exports, '__esModule', { value: true });

}));
