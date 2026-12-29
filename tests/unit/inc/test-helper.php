<?php
/**
 * Class Test_Helper
 *
 * @package sureforms
 */

namespace SRFM\Inc;

use stdClass; // Fixes "Class not found" error

// Override get_plugins in the same namespace.
function get_plugins() {
    return \SRFM\Inc\Test_Helper::$mock_plugins;
}

use Yoast\PHPUnitPolyfills\TestCases\TestCase;

use SRFM\Inc\Helper;

/**
 * Mock class for testing generate_unique_id
 */
class Mock_Empty_Table {
    /**
     * Always returns null to simulate no collision
     */
    public static function get( $id ) {
        return null;
    }
}

/**
 * Tests Plugin Initialization.
 *
 */
class Test_Helper extends TestCase {

    public static $mock_plugins = [];

    /**
     * Test if get_field_label_from_key is converting field key to label properly.
     */
    public function test_get_field_label_from_key() {
        $field_key = 'srfm-input-fe439fd2-lbl-RnVsbCBOYW1l-full-name';

        $result = Helper::get_field_label_from_key( $field_key );

        $this->assertEquals( 'Full Name', $result );
    }

    /**
     * Test if get_block_id_from_key is converting field key to block id properly.
     */
    public function test_get_block_id_from_key() {
        $testCases = [
            'simple input key' => [
                'input' => 'srfm-input-fe439fd2-lbl-RnVsbCBOYW1l-full-name',
                'expected' => 'fe439fd2'
            ],
            'input key with multi word slug' => [
                'input' => 'srfm-input-multi-choice-3ccec323-lbl-TXVsdGkgQ2hvaWNl-srfm-multi-choice',
                'expected' => '3ccec323'
            ],
            'invalid input key' => [
                'input' => 'srfm-input-invalid-key',
                'expected' => ''
            ],
            'input with empty key' => [
                'input' => '',
                'expected' => ''
            ],
        ];

        // Iterate through test cases and assert results.
        foreach ($testCases as $description => $testCase) {
            $this->assertEquals(
                $testCase['expected'],
                Helper::get_block_id_from_key($testCase['input']),
                "Failed asserting for case: {$description}"
            );
        }
    }

	/**
	 * Test get_common_err_msg returns expected array structure
	 */
	public function test_get_common_err_msg_returns_expected_structure() {
		$result = Helper::get_common_err_msg();

		// Test that result is an array
		$this->assertIsArray($result);

		// Test that array has exactly the expected keys
		$this->assertSame(
			['required', 'unique'],
			array_keys($result)
		);

		// Test that values are strings
		$this->assertIsString($result['required']);
		$this->assertIsString($result['unique']);
	}

	/**
	 * Test get_common_err_msg returns translated strings
	 */
	public function test_get_common_err_msg_returns_translated_strings() {
		// Store current locale
		$current_locale = get_locale();

		// Set locale to English to test base strings
		switch_to_locale('en_US');

		$result = Helper::get_common_err_msg();

		// Test English strings
		$this->assertSame('This field is required.', $result['required']);
		$this->assertSame('Value needs to be unique.', $result['unique']);

		// Restore original locale
		switch_to_locale($current_locale);
	}

	/**
	 * Test get_common_err_msg translations work
	 */
	public function test_get_common_err_msg_translations() {
		// Store current locale
		$current_locale = get_locale();

		// Test Spanish translation if available
		switch_to_locale('es_ES');

		// Register translations
		add_filter('gettext', function($translation, $text, $domain) {
			if ($domain !== 'sureforms') {
				return $translation;
			}

			$translations = [
				'This field is required.' => 'Este campo es obligatorio.',
				'Value needs to be unique.' => 'El valor debe ser único.',
			];

			return isset($translations[$text]) ? $translations[$text] : $translation;
		}, 10, 3);

		$result = Helper::get_common_err_msg();

		// Test Spanish strings (if translations are loaded)
		$this->assertNotSame('This field is required.', $result['required']);
		$this->assertNotSame('Value needs to be unique.', $result['unique']);

		// Restore original locale
		switch_to_locale($current_locale);
	}

	/**
     * Test scalar values are converted to strings
     *
     * @dataProvider provideScalarValues
     */
    public function test_get_string_value_scalar($input, $expected) {
        $result = Helper::get_string_value($input);
        $this->assertSame($expected, $result);
        $this->assertIsString($result);
    }

    /**
     * Data provider for scalar values
     */
    public function provideScalarValues() {
        return [
            'integer' => [42, '42'],
            'float' => [3.14, '3.14'],
            'string' => ['hello', 'hello'],
            'boolean true' => [true, '1'],
            'boolean false' => [false, ''],
        ];
    }

    /**
     * Test object with __toString method
     */
    public function test_get_string_value_object_with_to_string() {
        $obj = new class() {
            public function __toString() {
                return 'converted string';
            }
        };

        $result = Helper::get_string_value($obj);
        $this->assertSame('converted string', $result);
    }

    /**
     * Test object without __toString method
     */
    public function test_get_string_value_object_without_to_string() {
        $obj = new class() {};

        $result = Helper::get_string_value($obj);
        $this->assertSame('', $result);
    }

    /**
     * Test null value
     */
    public function test_get_string_value_null() {
        $result = Helper::get_string_value(null);
        $this->assertSame('', $result);
    }

    /**
     * Test array value
     */
    public function test_get_string_value_array() {
        $result = Helper::get_string_value(['test']);
        $this->assertSame('', $result);
    }

    /**
     * Test resource value
     */
    public function test_get_string_value_resource() {
        $handle = fopen('php://memory', 'r');
        $result = Helper::get_string_value($handle);
        $this->assertSame('', $result);
        fclose($handle);
    }

    /**
     * Test empty values
     *
     * @dataProvider provideEmptyValues
     */
    public function test_get_string_value_empty_values($input) {
        $result = Helper::get_string_value($input);
        $this->assertSame('', $result);
    }

    /**
     * Data provider for empty values
     */
    public function provideEmptyValues() {
        return [
            'empty array' => [[]],
            'null' => [null],
            'empty string' => [''],
            'false' => [false],
        ];
    }

	/**
     * Test sanitize_recursively with various input scenarios
     *
     * @dataProvider provideSanitizeTestCases
     */
    public function test_sanitize_recursively($function, $input, $expected, $message = '') {
        $result = Helper::sanitize_recursively($function, $input);
        $this->assertSame($expected, $result, $message);
    }

    /**
     * Test sanitize_email_header method.
     */
    public function test_sanitize_email_header() {
        // Test case 1: Empty input
        $input = '';
        $expected = '';
        $result = Helper::sanitize_email_header($input);
        $this->assertEquals($expected, $result, 'Failed asserting for empty input.');

        // Test case 2: Single valid email
        $input = 'john@example.com';
        $expected = 'john@example.com';
        $result = Helper::sanitize_email_header($input);
        $this->assertEquals($expected, $result, 'Failed asserting for single valid email.');

        // Test case 3: Single valid email with name
        $input = 'John Doe <john@example.com>';
        $expected = 'John Doe <john@example.com>';
        $result = Helper::sanitize_email_header($input);
        $this->assertEquals($expected, $result, 'Failed asserting for email with name.');

        // Test case 4: Multiple emails, with and without names
        $input = 'John Doe <john@example.com>, jane@example.com, "Admin" <admin@example.com>';
        $expected = 'John Doe <john@example.com>, jane@example.com, Admin <admin@example.com>';
        $result = Helper::sanitize_email_header($input);
        $this->assertEquals($expected, $result, 'Failed asserting for multiple emails.');

        // Test case 5: Invalid emails should be ignored
        $input = 'invalid-email, John Doe <john@example.com>';
        $expected = 'John Doe <john@example.com>';
        $result = Helper::sanitize_email_header($input);
        $this->assertEquals($expected, $result, 'Failed asserting that invalid emails are ignored.');

        // Test case 6: Emails with extra whitespace and quotes
        $input = ' "John Doe" <john@example.com> , jane@example.com ';
        $expected = 'John Doe <john@example.com>, jane@example.com';
        $result = Helper::sanitize_email_header($input);
        $this->assertEquals($expected, $result, 'Failed asserting trimming of whitespace and quotes.');
    }

    /**
     * Data provider for sanitize_recursively tests
     */
    public function provideSanitizeTestCases() {
        return [
            'simple array' => [
                'trim',
                ['  test  ', ' hello '],
                ['test', 'hello'],
                'Should trim all strings in array'
            ],

            'nested array' => [
                'trim',
                ['level1' => ['  nested  ', '  value  ']],
                ['level1' => ['nested', 'value']],
                'Should handle nested arrays'
            ],

            'deeply nested array' => [
                'trim',
                ['l1' => ['l2' => ['l3' => '  deep  ']]],
                ['l1' => ['l2' => ['l3' => 'deep']]],
                'Should handle deeply nested arrays'
            ],

            'mixed content array' => [
                'absint',
                ['1', '2.5', '-3', '0'],
                [1, 2, 3, 0],
                'Should convert strings to integers'
            ],

            'empty array' => [
                'trim',
                [],
                [],
                'Should handle empty arrays'
            ],

            'non-callable function' => [
                'non_existent_function',
                ['test'],
                ['test'],
                'Should return original array when function is not callable'
            ],

            'custom sanitization' => [
                function($value) { return strtoupper($value); },
                ['hello', 'world'],
                ['HELLO', 'WORLD'],
                'Should work with custom callbacks'
            ]
        ];
    }

    /**
     * Test with non-array input
     */
    public function test_sanitize_recursively_non_array() {
        $result = Helper::sanitize_recursively('trim', 'not an array');
        $this->assertSame([], $result, 'Should return empty array for non-array input');
    }

    /**
     * Test with null input
     */
    public function test_sanitize_recursively_null() {
        $result = Helper::sanitize_recursively('trim', null);
        $this->assertSame([], $result, 'Should return empty array for null input');
    }

	 /**
     * Test encryption with various inputs
     *
     * @dataProvider provideEncryptTestCases
     */
    public function test_encrypt($input, $expected, $message = '') {
        // Case 1: Input is null for sanitize_recursively.
        $result = Helper::encrypt($input);
        $this->assertSame($expected, $result, $message);

        // Case 2: Input contains HTML tags for encrypt.
        $input = '<b>hello</b>';
        $expected = rtrim(base64_encode('hello'), '=');
        $this->assertSame($expected, Helper::encrypt($input), 'Should strip HTML tags before encoding');
    }

    /**
     * Data provider for encryption tests
     */
    public function provideEncryptTestCases() {
        return [
            'simple string' => [
                'hello',
                'aGVsbG8',
                'Should correctly encode simple string'
            ],

            'string with special chars' => [
                'hello@world!123',
                'aGVsbG9Ad29ybGQhMTIz',
                'Should handle special characters'
            ],

            'empty string' => [
                '',
                '',
                'Should return empty string for empty input'
            ],

            'string with padding chars' => [
                'test==',
                'dGVzdD09',
                'Should handle strings containing pad characters'
            ],

            'unicode string' => [
                'héllo wörld',
                'aMOpbGxvIHfDtnJsZA',
                'Should handle unicode characters'
            ],
        ];
    }

    /**
     * Test invalid input types
     *
     * @dataProvider provideInvalidInputs
     */
    public function test_encrypt_invalid_inputs($input) {
        $result = Helper::encrypt($input);
        $this->assertSame('', $result, 'Should return empty string for invalid input');
    }

    /**
     * Data provider for invalid inputs
     */
    public function provideInvalidInputs() {
        return [
            'null' => [null],
            'integer' => [42],
            'float' => [3.14],
            'boolean' => [true],
            'array' => [['test']],
            'object' => [new stdClass()],
        ];
    }

    /**
    * Test validate_request_context method.
    *
    * This method tests various scenarios for the validate_request_context function,
    * including single key-value pair validations and multiple condition validations.
    * It covers the following cases:
    *
    * - A single key-value pair that matches (valid).
    * - A single key-value pair that does not match (invalid).
    * - Multiple conditions where all conditions match (valid).
    * - Multiple conditions where at least one condition does not match (invalid).
    * - Empty conditions with no matching request values.
    *
    * Each case ensures that the function behaves as expected in different scenarios
    * by asserting the returned boolean value.
    *
    * @return void
    */
    public function test_validate_request_context() {
        // Case 1: Single key-value pair that is valid.
        $_REQUEST = [
            'post_type' => 'post'
        ];
        $result = Helper::validate_request_context('post', 'post_type');
        $this->assertTrue($result, 'Failed: Single key-value pair valid case');

        // Case 2: Single key-value pair that is invalid.
        $_REQUEST = [
            'post_type' => 'page'
        ];
        $result = Helper::validate_request_context('post', 'post_type');
        $this->assertFalse($result, 'Failed: Single key-value pair invalid case');

        // Case 3: Multiple conditions that are valid.
        $_REQUEST = [
            'post_type' => 'post',
            'status' => 'publish'
        ];
        $conditions = [
            'post_type' => 'post',
            'status' => 'publish'
        ];
        $result = Helper::validate_request_context('', '', $conditions);
        $this->assertTrue($result, 'Failed: Multiple conditions valid case');

        // Case 4: Multiple conditions that are invalid.
        $_REQUEST = [
            'post_type' => 'post',
            'status' => 'draft'
        ];
        $conditions = [
            'post_type' => 'post',
            'status' => 'publish'
        ];
        $result = Helper::validate_request_context('', '', $conditions);
        $this->assertFalse($result, 'Failed: Multiple conditions invalid case');

        // Case 5: Empty conditions with no matching request values.
        $_REQUEST = [];
        $result = Helper::validate_request_context('post', 'post_type');
        $this->assertFalse($result, 'Failed: Empty conditions case');
    }

    /**
     * Test that the function returns the default excluded fields.
     */
    public function test_get_excluded_fields_default() {
        $expected = [ 'srfm-honeypot-field', 'g-recaptcha-response', 'srfm-sender-email-field', 'form-id' ];
        $result = Helper::get_excluded_fields();

        // Test that the result is an array.
        $this->assertIsArray( $result );

        // Test that the result is not empty.
        $this->assertNotEmpty( $result );

        // Test that the result is the expected value.
        $this->assertSame( $expected, $result );
    }

    /**
     * Test that the function returns the default excluded fields with additional fields.
     */
    public function test_is_valid_css_class_name()
    {
        // Valid class names
        $valid_class_names = [
            'my-class',
            'my_class',
            'class123',
            '名字123',        // Unicode characters
            'valid-name',
            'a',              // Single valid character
        ];

        foreach ($valid_class_names as $class_name) {
            $this->assertTrue(
                Helper::is_valid_css_class_name($class_name),
                "Expected '$class_name' to be a valid CSS class name."
            );
        }

        // Invalid class names
        $invalid_class_names = [
            '123class',       // Starts with a digit
            '-invalid-class', // Starts with a hyphen
            '_invalid',       // Starts with an underscore
            '',               // Empty string
        ];

        foreach ($invalid_class_names as $class_name) {
            $this->assertFalse(
                Helper::is_valid_css_class_name($class_name),
                "Expected '$class_name' to be an invalid CSS class name."
            );
        }
    }

     /**
     * Test the generic get_plugin_if_installed method.
     */
    public function test_get_plugin_if_installed() {
        // Case 1: Only premium plugin exists
        self::$mock_plugins = [
            'astra-pro-sites/astra-pro-sites.php' => [ 'Name' => 'Starter Templates Pro' ],
        ];
        $this->assertEquals(
            'astra-pro-sites/astra-pro-sites.php',
            Helper::get_plugin_if_installed(
                ['astra-pro-sites/astra-pro-sites.php', 'astra-sites/astra-sites.php'],
                'astra-sites/astra-sites.php'
            ),
            'Failed when only premium plugin is available'
        );

        // Case 2: Only free plugin exists
        self::$mock_plugins = [
            'astra-sites/astra-sites.php' => [ 'Name' => 'Starter Templates' ],
        ];
        $this->assertEquals(
            'astra-sites/astra-sites.php',
            Helper::get_plugin_if_installed(
                ['astra-pro-sites/astra-pro-sites.php', 'astra-sites/astra-sites.php'],
                'astra-sites/astra-sites.php'
            ),
            'Failed when only free plugin is available'
        );

        // Case 3: Both plugins exist, prefer first in array
        self::$mock_plugins = [
            'astra-pro-sites/astra-pro-sites.php' => [ 'Name' => 'Starter Templates Pro' ],
            'astra-sites/astra-sites.php' => [ 'Name' => 'Starter Templates' ],
        ];
        $this->assertEquals(
            'astra-pro-sites/astra-pro-sites.php',
            Helper::get_plugin_if_installed(
                ['astra-pro-sites/astra-pro-sites.php', 'astra-sites/astra-sites.php'],
                'astra-sites/astra-sites.php'
            ),
            'Failed when both plugins exist (should prefer premium)'
        );

        // Case 4: Neither plugin exists
        self::$mock_plugins = [
            'hello-dolly/hello.php' => [],
        ];
        $this->assertEquals(
            'astra-sites/astra-sites.php',
            Helper::get_plugin_if_installed(
                ['astra-pro-sites/astra-pro-sites.php', 'astra-sites/astra-sites.php'],
                'astra-sites/astra-sites.php'
            ),
            'Failed when no plugin found'
        );
    }

    /**
     * Test check_starter_template_plugin method (specific helper).
     */
    public function test_check_starter_template_plugin() {
        // Case 1: Only premium plugin
        self::$mock_plugins = [
            'astra-pro-sites/astra-pro-sites.php' => [ 'Name' => 'Starter Templates Pro' ],
        ];
        $this->assertEquals(
            'astra-pro-sites/astra-pro-sites.php',
            Helper::check_starter_template_plugin(),
            'Failed when premium plugin exists'
        );

        // Case 2: Only free plugin
        self::$mock_plugins = [
            'astra-sites/astra-sites.php' => [ 'Name' => 'Starter Templates' ],
        ];
        $this->assertEquals(
            'astra-sites/astra-sites.php',
            Helper::check_starter_template_plugin(),
            'Failed when only free plugin exists'
        );

        // Case 3: Both plugins (should prefer premium)
        self::$mock_plugins = [
            'astra-pro-sites/astra-pro-sites.php' => [ 'Name' => 'Starter Templates Pro' ],
            'astra-sites/astra-sites.php' => [ 'Name' => 'Starter Templates' ],
        ];
        $this->assertEquals(
            'astra-pro-sites/astra-pro-sites.php',
            Helper::check_starter_template_plugin(),
            'Failed when both plugins exist (should prefer premium)'
        );

        // Case 4: Neither plugin exists
        self::$mock_plugins = [
            'hello-dolly/hello.php' => [],
        ];
        $this->assertEquals(
            'astra-sites/astra-sites.php',
            Helper::check_starter_template_plugin(),
            'Failed when no starter plugin exists'
        );
    }

    /**
     * Test the join_strings method with various inputs.
     */
    public function test_join_strings() {
        $testCases = [
            'normal strings' => [
                'input' => ['class1', 'class2', 'class3'],
                'expected' => 'class1 class2 class3'
            ],
            'empty strings' => [
                'input' => ['class1', '', 'class2'],
                'expected' => 'class1 class2'
            ],
            'false values' => [
                'input' => ['class1', false, 'class2'],
                'expected' => 'class1 class2'
            ],
            'null values' => [
                'input' => ['class1', null, 'class2'],
                'expected' => 'class1 class2'
            ],
            'numeric values' => [
                'input' => ['class1', 123, 'class2'],
                'expected' => 'class1 class2'
            ],
            'mixed valid and invalid' => [
                'input' => ['class1', '', false, null, 'class2', 0, 'class3'],
                'expected' => 'class1 class2 class3'
            ]
        ];

        // Iterate through test cases and assert results
        foreach ($testCases as $description => $testCase) {
            $this->assertEquals(
                $testCase['expected'],
                Helper::join_strings($testCase['input']),
                "Failed asserting for case: {$description}"
            );
        }
    }

    /**
     * Test the get_gradient_css function with various inputs.
     */
    public function test_get_gradient_css() {
        $testCases = [
            'default values' => [
                'input' => [],
                'expected' => 'linear-gradient(90deg, #FFC9B2 0%, #C7CBFF 100%)'
            ],
            'custom linear gradient' => [
                'input' => ['linear', '#FF0000', '#00FF00', 10, 90, 45],
                'expected' => 'linear-gradient(45deg, #FF0000 10%, #00FF00 90%)'
            ],
            'custom radial gradient' => [
                'input' => ['radial', '#000000', '#FFFFFF', 20, 80],
                'expected' => 'radial-gradient(#000000 20%, #FFFFFF 80%)'
            ],
            'linear with zero values' => [
                'input' => ['linear', '#123456', '#654321', 0, 0, 0],
                'expected' => 'linear-gradient(0deg, #123456 0%, #654321 0%)'
            ],
            'radial with zero values' => [
                'input' => ['radial', '#ABCDEF', '#FEDCBA', 0, 0],
                'expected' => 'radial-gradient(#ABCDEF 0%, #FEDCBA 0%)'
            ],
        ];

        // Iterate through test cases and assert results.
        foreach ($testCases as $description => $testCase) {
            $this->assertEquals(
                $testCase['expected'],
                Helper::get_gradient_css(...$testCase['input']),
                "Failed asserting for case: {$description}"
            );
        }
    }

    /**
     * Test the get_background_classes method with various inputs.
     */
    public function test_get_background_classes() {
        $testCases = [
            'default background type' => [
                'input' => ['', '', ''],
                'expected' => 'srfm-bg-color'
            ],
            'background type: color, overlay: image (should ignore overlay)' => [
                'input' => ['color', 'image', ''],
                'expected' => 'srfm-bg-color'
            ],
            'background type: image, overlay: color (no bg image)' => [
                'input' => ['image', 'color', ''],
                'expected' => 'srfm-bg-image'
            ],
            'background type: image, overlay: color (with bg image)' => [
                'input' => ['image', 'color', 'example.jpg'],
                'expected' => 'srfm-bg-image srfm-overlay-color'
            ],
            'background type: image, overlay: gradient (no bg image)' => [
                'input' => ['image', 'gradient', ''],
                'expected' => 'srfm-bg-image'
            ],
            'background type: image, overlay: gradient (with bg image)' => [
                'input' => ['image', 'gradient', 'example.jpg'],
                'expected' => 'srfm-bg-image srfm-overlay-gradient'
            ],
            'background type: gradient, overlay: image (should ignore overlay)' => [
                'input' => ['gradient', 'image', ''],
                'expected' => 'srfm-bg-gradient'
            ],
            'background type: empty, overlay: image (should ignore overlay)' => [
                'input' => ['', 'image', ''],
                'expected' => 'srfm-bg-color'
            ],
            'background type: image, overlay: none (with bg image)' => [
                'input' => ['image', '', 'example.jpg'],
                'expected' => 'srfm-bg-image'
            ],
            'background type: image, overlay: none (no bg image)' => [
                'input' => ['image', '', ''],
                'expected' => 'srfm-bg-image'
            ],
        ];

        // Iterate through test cases and assert results.
        foreach ($testCases as $description => $testCase) {
            $this->assertEquals(
                $testCase['expected'],
                Helper::get_background_classes(...$testCase['input']),
                "Failed asserting for case: {$description}"
            );
        }
    }

    /**
     * Test the sanitize_textarea method with various inputs.
     */
    public function test_sanitize_textarea() {
        $testCases = [
            'plain text' => [
                'input'    => 'Hello, World!',
                'expected' => 'Hello, World!',
            ],
            'simple HTML tags' => [
                'input'    => '<p>Hello, <strong>World!</strong></p>',
                'expected' => '<p>Hello, <strong>World!</strong></p>',
            ],
            'special characters with newlines' => [
                'input'    => "Hello, World!\nThis is a test.",
                'expected' => "Hello, World!\nThis is a test.",
            ],
            'disallowed tags (script)' => [
                'input'    => 'Hello<script>alert("Hack");</script>World!',
                'expected' => 'HelloWorld!',
            ],
            'rich text with style' => [
                'input'    => '<h1><span style="color: rgb(230, 0, 0);">Rich text content</span></h1>',
                'expected' => '<h1><span style="color: rgb(230, 0, 0);">Rich text content</span></h1>',
            ],
            'empty input' => [
                'input'    => '',
                'expected' => '',
            ],
            'content after svg with unclosed child' => [
                'input'    => '<p>Before</p><svg><path d="M0 0"></svg><p>After</p>',
                'expected' => '<p>Before</p><p>After</p>',
            ],
        ];


        // Iterate through test cases and assert results.
        foreach ($testCases as $description => $testCase) {
            $this->assertEquals(
                $testCase['expected'],
                Helper::sanitize_textarea($testCase['input']),
                "Failed asserting for case: {$description}"
            );
        }
    }

    /**
     * Script and style elements go with their content; everything else stays byte for byte.
     *
     * @dataProvider data_strip_script_style_elements
     *
     * @param mixed  $input    Input.
     * @param string $expected Expected output.
     */
    public function test_strip_script_style_elements( $input, $expected ) {
        $output = Helper::strip_script_style_elements( $input );

        $this->assertSame( $expected, $output );
        // Pro strips before calling sanitize_textarea() and relies on nothing being left to remove.
        $this->assertSame( $output, Helper::strip_script_style_elements( $output ) );
    }

    /**
     * Data for test_strip_script_style_elements().
     *
     * @return array<string,array{0:mixed,1:string}>
     */
    public function data_strip_script_style_elements() {
        $rich = '<h1><span style="color: rgb(230, 0, 0);">T</span></h1><ol><li data-list="bullet">a &gt; b</li></ol><p><a href="https://example.com/?a=1&amp;b=2">é 日本</a><br></p>';

        return [
            'rich text'                       => [ $rich, $rich ],
            'rich text around an element'     => [ $rich . '<style>p{color:red}</style>' . $rich, $rich . $rich ],
            'attributes, case and newlines'   => [ "a<ScRiPt type=\"x\">\n1 > 0\n</sCrIpT>b", 'ab' ],
            'several elements'                => [ 'a<script>1</script>b<style>2</style>c<script>3</script>d', 'abcd' ],
            'ends at the first end tag'       => [ '<script>1</script>b</script>', 'b</script>' ],
            'other element name inside'       => [ 'a<style>1<script>2</style>b</script>c', 'ab</script>c' ],
            'unclosed start tag keeps text'   => [ 'How do I add <script src="x"> to my page?', 'How do I add <script src="x"> to my page?' ],
            'unclosed before a closed one'    => [ 'a <style> b <script>1</script> c', 'a <style> b  c' ],
            'start tag without >'             => [ 'a <script b</script>c', 'a <script b</script>c' ],
            'end tag only'                    => [ 'a</style>b', 'a</style>b' ],
            'start tag joined by a removal'   => [ 'a<scrip<script>1</script>t>2</script>b', 'ab' ],
            'end tag joined by a removal'     => [ 'a<script>1</scr<style>2</style>ipt>b', 'ab' ],
            'start tag reopened by a removal' => [ 'a<style <script>1</script>>2</style>b', 'ab' ],
            'start tag left without its >'    => [ 'a<style <script>1</script> 2</style>b', 'ab' ],
            'inner element ends first'        => [ '<script <style>x</style>y</script>z', 'z' ],
            'end tag joined, then another'    => [ '<style>1</st<script>2</script>yle>3</style>4', '3</style>4' ],
            'end tag right after the start'   => [ '<style<script>x</script>>', '<style>' ],
            'empty string'                    => [ '', '' ],
            'null'                            => [ null, '' ],
            'array'                           => [ [ '<script>1</script>' ], '' ],
        ];
    }

    /**
     * The cost of removing script and style elements stays proportional to the length of the value.
     *
     * Each value takes well under a second; the limit only leaves room for a slow CI runner.
     *
     * @dataProvider data_sanitize_textarea_long_values
     *
     * @param string $value    Value.
     * @param string $expected Value without its script and style elements.
     */
    public function test_sanitize_textarea_handles_long_markup_quickly( $value, $expected ) {
        $start = microtime( true );
        Helper::sanitize_textarea( $value );

        $this->assertLessThan( 3, microtime( true ) - $start );
        $this->assertSame( $expected, Helper::strip_script_style_elements( $value ) );
    }

    /**
     * Data for test_sanitize_textarea_handles_long_markup_quickly().
     *
     * @return array<string,array{0:string,1:string}>
     */
    public function data_sanitize_textarea_long_values() {
        return [
            'nested elements'     => [ str_repeat( '<style', 1700 ) . str_repeat( '<scrip', 600 ) . str_repeat( 't></script>', 600 ), str_repeat( '<style', 1700 ) ],
            'unclosed start tags' => [ str_repeat( '<style>', 45000 ) . '</script>', str_repeat( '<style>', 45000 ) . '</script>' ],
        ];
    }

    /**
     * No block comment delimiter of a visitor's answer reaches kses, where WordPress 7.1 and
     * older parse blocks and can make a short answer many times longer. Checked on each pass:
     * the stored answer, the email's copy and the smart tag value in the email body.
     *
     * @dataProvider data_block_delimiters
     *
     * @param string $answer Visitor's answer.
     */
    public function test_block_delimiters_of_an_answer_never_reach_kses( $answer ) {
        $delimiter = '#<!--\s*+/?wp:#i';
        $seen      = [];
        $spy       = static function ( $content ) use ( &$seen ) {
            $seen[] = $content;
            return $content;
        };

        add_filter( 'pre_kses', $spy, 1 );
        $stored = Helper::sanitize_by_field_type( [ 'srfm-textarea-abc-lbl-x' => $answer ] )['srfm-textarea-abc-lbl-x'];
        $email  = Helper::esc_textarea( html_entity_decode( $stored ) );
        $tag    = Helper::neutralize_block_delimiters( html_entity_decode( Helper::sanitize_textarea_answer( $stored ) ) );
        Helper::kses_post( $tag );
        remove_filter( 'pre_kses', $spy, 1 );

        $this->assertNotEmpty( $seen );
        foreach ( array_merge( $seen, [ $stored, $email, $tag ] ) as $content ) {
            $this->assertDoesNotMatchRegularExpression( $delimiter, $content );
        }
        $this->assertSame( [], parse_blocks( $stored )[0]['blockName'] ?? [] );
    }

    /**
     * Data for test_block_delimiters_of_an_answer_never_reach_kses().
     *
     * @return array<string,array{0:string}>
     */
    public function data_block_delimiters() {
        return [
            'unclosed openers'           => [ str_repeat( '<!-- wp:a -->', 80 ) ],
            'closer and void'            => [ 'x<!-- /wp:a -->y<!-- wp:a /-->z' ],
            'namespace and attributes'   => [ '<!-- wp:core/html {"a":"<b>"} -->x' ],
            'tab, newline, no space'     => [ "<!--\twp:a -->\n<!--\nwp:a --><!--wp:a -->" ],
            'joined by a script removal' => [ '<!<script>1</script>-- wp:a -->' ],
            'encoded, decoded later'     => [ '&lt;!-- wp:a --&gt;&amp;lt;!-- wp:b --&gt;' ],
            'bytes kses removes first'   => [ "<\x01!-- wp:a --><!\x0B-- wp:b --><!-\x1F- wp:c -->" ],
            'joined by an svg removal'   => [ '<<svg>!-- wp:a --><!<svg>-- wp:b --></svg>' ],
            'encoded svg join'           => [ '&lt;&lt;svg&gt;!-- wp:a --&gt;' ],
        ];
    }

    /**
     * A visitor's answer keeps its text, ordinary comments stay comments, and content that is
     * not an answer, such as a Post Creation template in Business, keeps its blocks.
     */
    public function test_sanitize_textarea_answer() {
        $block = '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->';

        $this->assertSame( $block, Helper::sanitize_textarea( $block ) );
        $this->assertSame( '<p>a &lt;!-- wp:a --&gt; b &lt;!-- note --&gt;</p>', Helper::sanitize_textarea_answer( '<p>a <!-- wp:a --> b <!-- note --></p>' ) );
        $this->assertSame( '<p>1 &lt; 2, a &lt;&lt; b</p>', Helper::sanitize_textarea_answer( '<p>1 < 2, a << b</p>' ) );
        $this->assertSame( '<p>Hello, <strong>World!</strong></p>', Helper::sanitize_textarea_answer( '<p>Hello, <strong>World!</strong></p>' ) );
    }

    /**
     * Every comment start becomes text, including one a later removal could join, and running it again changes nothing.
     */
    public function test_neutralize_block_delimiters() {
        $cases = [
            'opener'               => [ '<!-- wp:a -->', '&lt;!-- wp:a -->' ],
            'closer'               => [ '<!-- /wp:a -->', '&lt;!-- /wp:a -->' ],
            'namespace, case, tab' => [ "<!--\tWP:core/html -->", "&lt;!--\tWP:core/html -->" ],
            'no space'             => [ '<!--wp:a -->', '&lt;!--wp:a -->' ],
            'ordinary comment'     => [ '<!-- note -->', '&lt;!-- note -->' ],
            'doctype'              => [ '<!DOCTYPE html>', '&lt;!DOCTYPE html>' ],
            'bytes kses removes'   => [ "<\x01!-- wp:a -->", '&lt;!-- wp:a -->' ],
            'before another <'     => [ '<<b>!-- wp:a -->', '&lt;<b>!-- wp:a -->' ],
            'at the end'           => [ 'a <', 'a &lt;' ],
            'tag kept'             => [ '<p>x</p>', '<p>x</p>' ],
            'already text'         => [ '&lt;!-- wp:a -->', '&lt;!-- wp:a -->' ],
            'plain text'           => [ 'wp: is a prefix', 'wp: is a prefix' ],
            'empty'                => [ '', '' ],
        ];

        foreach ( $cases as $description => list( $input, $expected ) ) {
            $output = Helper::neutralize_block_delimiters( $input );
            $this->assertSame( $expected, $output, $description );
            $this->assertSame( $output, Helper::neutralize_block_delimiters( $output ), $description );
        }
    }

    /**
     * A submitted textarea answer is sanitized without blocks; other types keep their sanitizer.
     */
    public function test_get_field_type_sanitize_function() {
        $this->assertSame( [ Helper::class, 'sanitize_textarea_answer' ], Helper::get_field_type_sanitize_function( 'textarea' ) );
        $this->assertSame( 'sanitize_email', Helper::get_field_type_sanitize_function( 'email' ) );
        $this->assertSame( 'sanitize_text_field', Helper::get_field_type_sanitize_function( 'input' ) );
        $this->assertSame( 'sanitize_text_field', Helper::get_field_type_sanitize_function( 'unknown' ) );
    }

    /**
     * A pattern that fails gives no estimate, so the value counts as too costly instead of free.
     */
    public function test_get_sanitize_cost_is_inf_when_a_pattern_fails() {
        $jit   = ini_get( 'pcre.jit' );
        $limit = ini_get( 'pcre.backtrack_limit' );
        ini_set( 'pcre.jit', '0' );
        ini_set( 'pcre.backtrack_limit', '1' );

        try {
            $cost = Helper::get_sanitize_cost( [ 'srfm-textarea-abc-lbl-x' => '&lt;&lt;' ] );
        } finally {
            ini_set( 'pcre.jit', $jit );
            ini_set( 'pcre.backtrack_limit', $limit );
        }

        $this->assertSame( INF, $cost );
    }

    /**
     * Test the esc_textarea method with various inputs.
     */
    public function test_esc_textarea() {
        $testCases = [
            'plain text' => [
                'input'    => 'Hello, World!',
                'expected' => '<p>Hello, World!</p>',
            ],
            'special characters with newlines' => [
                'input'    => "Hello, World!\nThis is a test.",
                'expected' => "<p>Hello, World!<br />This is a test.</p>",
            ],
            'empty input' => [
                'input'    => '',
                'expected' => '',
            ],
        ];


        // Iterate through test cases and assert results.
        foreach ($testCases as $description => $testCase) {
            $this->assertEquals(
                $testCase['expected'],
                Helper::esc_textarea($testCase['input']),
                "Failed asserting for case: {$description}"
            );
        }
    }
    /**
     * Every `{` and `[`, literal or as a character reference, gets a word joiner
     * that kses keeps, so no smart tag or shortcode is left to run.
     */
    public function test_neutralize_tokens() {
        $wj = "\u{2060}";

        $this->assertSame( "{{$wj}admin_email} [{$wj}x] }]", Helper::neutralize_tokens( '{admin_email} [x] }]' ) );
        $this->assertSame( "{{$wj}a} [{$wj}b] [{$wj}c] {{$wj}d}", Helper::neutralize_tokens( '&#123;a} &#x5B;b] &#91c] &lbrace;d}' ) );
        $this->assertSame( '&#913; &amp; &lt; &#125;', Helper::neutralize_tokens( '&#913; &amp; &lt; &#125;' ), 'References to other characters are left as they are.' );
        $this->assertSame( "{{$wj}a}", Helper::neutralize_tokens( Helper::neutralize_tokens( '{a}' ) ), 'Running it twice changes nothing.' );
        $this->assertSame( "\xFF{{$wj}a}", Helper::neutralize_tokens( "\xFF{a}" ), 'Invalid UTF-8 is not emptied.' );

        $out = wp_kses_post( '<p title="' . esc_attr( Helper::neutralize_tokens( '&#123;admin_email&#125;' ) ) . '">' . Helper::neutralize_tokens( '&#123;admin_email&#125; &#91;srfm_show_entries]' ) . '</p>' );
        $this->assertDoesNotMatchRegularExpression( '/[{\[](?!\x{2060})/u', $out, 'kses brings no token back.' );
    }

    /**
     * Test the strip_js_attributes method with various inputs.
     */
    public function test_strip_js_attributes() {
        $testCases = [
            'removes script tag' => [
            'input' => '<div>Hello<script>alert("x")</script>World</div>',
            'expected' => '<body><div>HelloWorld</div></body>',
            ],
            'removes onclick attribute' => [
                'input' => '<button onclick="doSomething()">Click</button>',
                'expected' => '<body><button>Click</button></body>',
            ],
            'multiple on* attributes removed' => [
                'input' => '<div onmouseover="x" onload="y">Text</div>',
                'expected' => '<body><div>Text</div></body>',
            ],
            'preserves safe attributes' => [
                'input' => '<img src="test.jpg" alt="image">',
                'expected' => '<body><img src="test.jpg" alt="image"></body>',
            ],
            'mixed safe and unsafe attributes' => [
                'input' => '<a href="#" onclick="bad()">Link</a>',
                'expected' => '<body><a href="#">Link</a></body>',
            ],
            'nested script and event attributes' => [
                'input' => '<div><script>alert(1)</script><span onclick="x()">Test</span></div>',
                'expected' => '<body><div><span>Test</span></div></body>',
            ],
            'invalid html gracefully handled' => [
                'input' => '<div><button onclick="bad()">Click',
                'expected' => '<body><div><button>Click</button></div></body>',
            ],
            'image tag with onerror attribute' => [
                'input' => '<img src=x onerror=alert(1)>',
                'expected' => '<body><img src="x"></body>',
            ],
        ];
        // Iterate through test cases and assert results.
        foreach ($testCases as $description => $testCase) {
            $this->assertSame(
                $testCase['expected'],
                Helper::strip_js_attributes($testCase['input']),
                "Failed asserting for case: {$description}"
            );
        }
    }

    /**
     * Test strip_js_attributes() with the $remove_link_target parameter.
     */
    public function test_strip_js_attributes_remove_link_target() {
        $html = '<p><a href="https://example.com" target="_blank" rel="noopener noreferrer">Visit</a></p>';

        // target="_blank" is preserved when $remove_link_target = false (default).
        $this->assertSame(
            '<body><p><a href="https://example.com" target="_blank" rel="noopener noreferrer">Visit</a></p></body>',
            Helper::strip_js_attributes($html, false),
            'target="_blank" should be preserved when $remove_link_target is false'
        );

        // target="_blank" is removed when $remove_link_target = true.
        $result = Helper::strip_js_attributes($html, true);
        $this->assertStringNotContainsString('target="_blank"', $result, 'target should be removed when $remove_link_target is true');
        $this->assertStringNotContainsString('noopener', $result, 'noopener should be stripped from rel when $remove_link_target is true');
        $this->assertStringNotContainsString('noreferrer', $result, 'noreferrer should be stripped from rel when $remove_link_target is true');

        // rel="nofollow noopener noreferrer" retains nofollow when target is stripped, with no extra whitespace.
        $html_with_nofollow = '<a href="https://example.com" target="_blank" rel="nofollow noopener noreferrer">Link</a>';
        $result_nofollow    = Helper::strip_js_attributes($html_with_nofollow, true);
        $this->assertStringNotContainsString('target', $result_nofollow, 'target should be removed');
        $this->assertStringContainsString('rel="nofollow"', $result_nofollow, 'rel should be exactly "nofollow" with no extra whitespace');
        $this->assertStringNotContainsString('noopener', $result_nofollow, 'noopener should be stripped');
        $this->assertStringNotContainsString('noreferrer', $result_nofollow, 'noreferrer should be stripped');
    }

    /**
     * Test the has_pro method to check if SureForms Pro plugin is installed.
     */
    public function test_has_pro() {
        // Case 1: When SRFM_PRO_VER is not defined (should return false)
        if (defined('SRFM_PRO_VER')) {
            // If constant is already defined, we need to test differently
            $this->assertTrue(
                Helper::has_pro(),
                'Failed: has_pro should return true when SRFM_PRO_VER is defined'
            );
        } else {
            $this->assertFalse(
                Helper::has_pro(),
                'Failed: has_pro should return false when SRFM_PRO_VER is not defined'
            );

            // Case 2: Define the constant and test again
            define('SRFM_PRO_VER', '1.0.0');
            $this->assertTrue(
                Helper::has_pro(),
                'Failed: has_pro should return true when SRFM_PRO_VER is defined'
            );
        }
    }

    /**
     * Mock data for SMTP detection tests
     */
    public static $mock_active_plugins = [];
    public static $mock_network_plugins = [];
    public static $mock_is_multisite = false;

    /**
     * Reset SMTP test data
     */
    public function reset_smtp_test_data() {
        self::$mock_active_plugins = [];
        self::$mock_network_plugins = [];
        self::$mock_is_multisite = false;
    }

    /**
     * Helper function to set up SMTP plugin mocks
     *
     * @param array $active_plugins Array of active plugins to mock
     * @param array $network_plugins Array of network plugins to mock (for multisite)
     * @param bool  $is_multisite Whether to simulate multisite environment
     */
    public function setup_smtp_plugin_mocks( $active_plugins = [], $network_plugins = [], $is_multisite = false ) {
        // Clear any existing filters
        remove_all_filters('pre_option_active_plugins');
        remove_all_filters('pre_site_option_active_sitewide_plugins');
        remove_all_filters('pre_option_is_multisite');

        // Set up new filters
        add_filter('pre_option_active_plugins', function() use ($active_plugins) {
            return $active_plugins;
        });

        add_filter('pre_site_option_active_sitewide_plugins', function() use ($network_plugins) {
            return $network_plugins;
        });

        if ($is_multisite) {
            add_filter('pre_option_is_multisite', '__return_true');
        } else {
            add_filter('pre_option_is_multisite', '__return_false');
        }
    }

    /**
     * Helper function to set up multisite SMTP plugin mocks with time-based values
     *
     * @param array $active_plugins Array of site-level active plugins
     * @param array $network_plugins Array of network-activated plugins (without time values)
     */
    public function setup_multisite_smtp_mocks( $active_plugins = [], $network_plugins = [] ) {
        // Convert network plugins array to time-based format
        $network_with_time = [];
        foreach ($network_plugins as $plugin) {
            $network_with_time[$plugin] = time();
        }

        $this->setup_smtp_plugin_mocks($active_plugins, $network_with_time, true);
    }

    /**
     * Test is_any_smtp_plugin_active - should return false when no plugins are active
     */
    public function test_is_any_smtp_plugin_active_no_plugins() {
        $this->reset_smtp_test_data();
        $this->setup_smtp_plugin_mocks();

        $result = Helper::is_any_smtp_plugin_active();

        $this->assertFalse($result);
    }

    /**
     * Test is_any_smtp_plugin_active - should return true when WP Mail SMTP is active
     */
    public function test_is_any_smtp_plugin_active_wp_mail_smtp() {
        $this->reset_smtp_test_data();
        $this->setup_smtp_plugin_mocks([
            'wp-mail-smtp/wp_mail_smtp.php',
            'akismet/akismet.php'
        ]);

        $result = Helper::is_any_smtp_plugin_active();

        $this->assertTrue($result);
    }

    /**
     * Test is_any_smtp_plugin_active - should return false with old incorrect WP Mail SMTP path
     */
    public function test_is_any_smtp_plugin_active_old_wp_mail_smtp_path() {
        $this->reset_smtp_test_data();
        $this->setup_smtp_plugin_mocks([
            'wp-mail-smtp/wp-mail-smtp.php', // Old incorrect path with hyphens
            'akismet/akismet.php'
        ]);

        $result = Helper::is_any_smtp_plugin_active();

        $this->assertFalse($result);
    }

    /**
     * Test is_any_smtp_plugin_active - Newsletter is a newsletter sender, not a
     * wp_mail() transport, so it must not hide "No SMTP plugin detected".
     */
    public function test_is_any_smtp_plugin_active_newsletter() {
        $this->reset_smtp_test_data();
        $this->setup_smtp_plugin_mocks([
            'newsletter/plugin.php',
            'akismet/akismet.php'
        ]);

        $result = Helper::is_any_smtp_plugin_active();

        $this->assertFalse($result);
    }

    /**
     * Test is_any_smtp_plugin_active - should return false with old incorrect Newsletter path
     */
    public function test_is_any_smtp_plugin_active_old_newsletter_path() {
        $this->reset_smtp_test_data();
        $this->setup_smtp_plugin_mocks([
            'newsletter/newsletter.php', // Old incorrect path
            'akismet/akismet.php'
        ]);

        $result = Helper::is_any_smtp_plugin_active();

        $this->assertFalse($result);
    }

    /**
     * Test is_any_smtp_plugin_active - should return true when SureMails is active
     */
    public function test_is_any_smtp_plugin_active_suremails() {
        $this->reset_smtp_test_data();
        $this->setup_smtp_plugin_mocks([
            'suremails/suremails.php',
            'akismet/akismet.php'
        ]);

        $result = Helper::is_any_smtp_plugin_active();

        $this->assertTrue($result);
    }

    /**
     * Test is_any_smtp_plugin_active - should return true when Site Mailer is active
     */
    public function test_is_any_smtp_plugin_active_site_mailer() {
        $this->reset_smtp_test_data();
        $this->setup_smtp_plugin_mocks([
            'site-mailer/site-mailer.php',
            'akismet/akismet.php'
        ]);

        $result = Helper::is_any_smtp_plugin_active();

        $this->assertTrue($result);
    }

    /**
     * Test is_any_smtp_plugin_active - should return true when multiple SMTP plugins are active
     */
    public function test_is_any_smtp_plugin_active_multiple() {
        $this->reset_smtp_test_data();
        $this->setup_smtp_plugin_mocks([
            'wp-mail-smtp/wp_mail_smtp.php',
            'newsletter/plugin.php',
            'fluent-smtp/fluent-smtp.php',
            'akismet/akismet.php'
        ]);

        $result = Helper::is_any_smtp_plugin_active();

        $this->assertTrue($result);
    }

    /**
     * Test is_any_smtp_plugin_active - should return false when only non-SMTP plugins are active
     */
    public function test_is_any_smtp_plugin_active_non_smtp_plugins() {
        $this->reset_smtp_test_data();
        $this->setup_smtp_plugin_mocks([
            'akismet/akismet.php',
            'jetpack/jetpack.php',
            'contact-form-7/wp-contact-form-7.php'
        ]);

        $result = Helper::is_any_smtp_plugin_active();

        $this->assertFalse($result);
    }

    /**
     * Test is_any_smtp_plugin_active - multisite with network active SMTP plugins
     */
    public function test_is_any_smtp_plugin_active_multisite_network() {
        $this->reset_smtp_test_data();

        // Mock is_multisite() to return true
        add_filter('ms_is_switched', '__return_false');

        add_filter('pre_option_active_plugins', function() {
            return [
                'akismet/akismet.php'
            ];
        });

        add_filter('pre_site_option_active_sitewide_plugins', function() {
            return [
                'wp-mail-smtp/wp_mail_smtp.php' => time(),
                'some-network-plugin/plugin.php' => time()
            ];
        });

        // Skip test if not in multisite environment
        if ( ! is_multisite() ) {
            $this->markTestSkipped( 'This test requires a multisite environment.' );
            return;
        }

        $result = Helper::is_any_smtp_plugin_active();

        $this->assertTrue($result);
    }

    /**
     * Test is_any_smtp_plugin_active - multisite with both site and network plugins
     */
    public function test_is_any_smtp_plugin_active_multisite_both() {
        $this->reset_smtp_test_data();

        // Skip test if not in multisite environment
        if ( ! is_multisite() ) {
            $this->markTestSkipped( 'This test requires a multisite environment.' );
            return;
        }

        $this->setup_multisite_smtp_mocks(
            ['newsletter/plugin.php', 'akismet/akismet.php'], // site plugins
            ['fluent-smtp/fluent-smtp.php', 'some-network-plugin/plugin.php'] // network plugins
        );

        $result = Helper::is_any_smtp_plugin_active();

        $this->assertTrue($result);
    }

    /**
     * Test is_any_smtp_plugin_active - multisite with no SMTP plugins
     */
    public function test_is_any_smtp_plugin_active_multisite_no_smtp() {
        $this->reset_smtp_test_data();

        add_filter('pre_option_active_plugins', function() {
            return [
                'akismet/akismet.php'
            ];
        });

        add_filter('pre_site_option_active_sitewide_plugins', function() {
            return [
                'some-network-plugin/plugin.php' => time()
            ];
        });

        // Skip test if not in multisite environment
        if ( ! is_multisite() ) {
            $this->markTestSkipped( 'This test requires a multisite environment.' );
            return;
        }

        $result = Helper::is_any_smtp_plugin_active();

        $this->assertFalse($result);
    }

    /**
     * Test is_any_smtp_plugin_active - should test all SMTP plugins in the detection array
     */
    public function test_is_any_smtp_plugin_active_all_smtp_plugins() {
        $smtp_plugins = [
            'wp-mail-smtp/wp_mail_smtp.php',
            'post-smtp/postman-smtp.php',
            'easy-wp-smtp/easy-wp-smtp.php',
            'wp-smtp/wp-smtp.php',
            'fluent-smtp/fluent-smtp.php',
            'pepipost-smtp/pepipost-smtp.php',
            'mail-bank/wp-mail-bank.php',
            'smtp-mailer/smtp-mailer.php',
            'suremails/suremails.php',
            'site-mailer/site-mailer.php',
        ];

        foreach ($smtp_plugins as $plugin) {
            $this->reset_smtp_test_data();

            add_filter('pre_option_active_plugins', function() use ($plugin) {
                return [$plugin, 'akismet/akismet.php'];
            });

            add_filter('pre_site_option_active_sitewide_plugins', function() {
                return [];
            });

            add_filter('pre_option_is_multisite', '__return_false');

            $result = Helper::is_any_smtp_plugin_active();

            $this->assertTrue($result, "Plugin $plugin should be detected as SMTP plugin");

            // Clean up filters for next iteration
            remove_all_filters('pre_option_active_plugins');
            remove_all_filters('pre_site_option_active_sitewide_plugins');
            remove_all_filters('pre_option_is_multisite');
        }
    }

    /**
     * Test is_any_smtp_plugin_active - should return correct type (boolean)
     */
    public function test_is_any_smtp_plugin_active_return_type() {
        $this->reset_smtp_test_data();

        // Test with no plugins
        add_filter('pre_option_active_plugins', function() {
            return [];
        });

        add_filter('pre_site_option_active_sitewide_plugins', function() {
            return [];
        });

        add_filter('pre_option_is_multisite', '__return_false');

        $result_false = Helper::is_any_smtp_plugin_active();
        $this->assertIsBool($result_false);
        $this->assertFalse($result_false);

        // Clean up filters
        remove_all_filters('pre_option_active_plugins');
        remove_all_filters('pre_site_option_active_sitewide_plugins');
        remove_all_filters('pre_option_is_multisite');

        // Test with SMTP plugin
        add_filter('pre_option_active_plugins', function() {
            return ['wp-mail-smtp/wp_mail_smtp.php'];
        });

        add_filter('pre_site_option_active_sitewide_plugins', function() {
            return [];
        });

        add_filter('pre_option_is_multisite', '__return_false');

        $result_true = Helper::is_any_smtp_plugin_active();
        $this->assertIsBool($result_true);
        $this->assertTrue($result_true);
    }

    /**
     * Test is_any_smtp_plugin_active - should handle empty/false plugin options
     */
    public function test_is_any_smtp_plugin_active_empty_options() {
        $this->reset_smtp_test_data();

        // Mock get_option to return false (option doesn't exist)
        add_filter('pre_option_active_plugins', function() {
            return false;
        });

        add_filter('pre_site_option_active_sitewide_plugins', function() {
            return false;
        });

        add_filter('pre_option_is_multisite', '__return_false');

        $result = Helper::is_any_smtp_plugin_active();

        $this->assertFalse($result);
    }

    /**
     * Test is_any_smtp_plugin_active - performance test with large plugin list
     */
    public function test_is_any_smtp_plugin_active_performance() {
        $this->reset_smtp_test_data();

        // Create a large list of non-SMTP plugins
        $large_plugin_list = [];
        for ($i = 0; $i < 100; $i++) {
            $large_plugin_list[] = "plugin-$i/plugin-$i.php";
        }
        // Add one SMTP plugin at the end
        $large_plugin_list[] = 'wp-mail-smtp/wp_mail_smtp.php';

        add_filter('pre_option_active_plugins', function() use ($large_plugin_list) {
            return $large_plugin_list;
        });

        add_filter('pre_site_option_active_sitewide_plugins', function() {
            return [];
        });

        add_filter('pre_option_is_multisite', '__return_false');

        $start_time = microtime(true);
        $result = Helper::is_any_smtp_plugin_active();
        $end_time = microtime(true);

        $execution_time = $end_time - $start_time;

        $this->assertTrue($result);
        $this->assertLessThan(0.1, $execution_time, 'Function should execute quickly even with many plugins');
	}

	/**
     * Test apply_filters_as_array method.
     */
    public function test_apply_filters_as_array() {
        // Test case 1: Empty filter name should return default array
        $default = ['test'];
        $result = Helper::apply_filters_as_array('', $default);
        $this->assertTrue(
            is_array($result),
            'Empty filter name should return array'
        );
        $this->assertSame(
            $default,
            $result,
            'Empty filter name should return default array unchanged'
        );

        // Test case 2: Non-array default should be converted to empty array
        $result = Helper::apply_filters_as_array('test_filter', 'string');
        $this->assertTrue(
            is_array($result),
            'Non-array default should be converted to array'
        );
        $this->assertEmpty(
            $result,
            'Non-array default should be converted to empty array'
        );

        // Test case 3: Valid filter returning non-empty array should return that array
        $expected = ['filtered'];
        add_filter('test_filter_valid', function($value) use ($expected) {
            return $expected;
        });

        $result = Helper::apply_filters_as_array('test_filter_valid', ['default']);
        $this->assertTrue(
            is_array($result),
            'Filter result should be array'
        );
        $this->assertSame(
            $expected,
            $result,
            'Should return array from filter'
        );

        // Test case 4: Filter returning non-array should return default
        add_filter('test_filter_invalid', function($value) {
            return 'not an array';
        });

        $default = ['default'];
        $result = Helper::apply_filters_as_array('test_filter_invalid', $default);
        $this->assertSame(
            $default,
            $result,
            'Should return default when filter returns non-array'
        );
    }

    /**
     * Test get_forms_with_entry_counts method.
     *
     * @since 1.9.1
     */
    public function test_get_forms_with_entry_counts() {
        // Skip test if SRFM_FORMS_POST_TYPE is not defined.
        if ( ! defined( 'SRFM_FORMS_POST_TYPE' ) ) {
            $this->markTestSkipped( 'SRFM_FORMS_POST_TYPE constant is not defined' );
        }

        // Since we cannot easily mock the static Entries::get_entries_count_after method,
        // we'll test the method's behavior with forms only (without entry counts).
        // This still tests the core functionality: filtering published forms, handling blank titles,
        // sorting, and limiting results.

        // Create mock forms.
        $form1_id = wp_insert_post([
            'post_type' => SRFM_FORMS_POST_TYPE,
            'post_status' => 'publish',
            'post_title' => 'Contact Form'
        ]);

        $form2_id = wp_insert_post([
            'post_type' => SRFM_FORMS_POST_TYPE,
            'post_status' => 'publish',
            'post_title' => 'Newsletter Signup'
        ]);

        $form3_id = wp_insert_post([
            'post_type' => SRFM_FORMS_POST_TYPE,
            'post_status' => 'publish',
            'post_title' => ''  // Test blank title
        ]);

        // Create a draft form (should not be included).
        $draft_form_id = wp_insert_post([
            'post_type' => SRFM_FORMS_POST_TYPE,
            'post_status' => 'draft',
            'post_title' => 'Draft Form'
        ]);

        // Count forms before to account for forms from other tests.
        $baseline = Helper::get_forms_with_entry_counts(strtotime('-7 days'));
        $baseline_count = count($baseline);

        // Re-fetch after creating our forms.
        $result = Helper::get_forms_with_entry_counts(strtotime('-7 days'));

        // Should include our 3 published forms on top of baseline.
        $this->assertGreaterThanOrEqual(3, count($result), 'Should return at least our 3 published forms');

        // Check that all results have the expected structure.
        foreach ($result as $form) {
            $this->assertArrayHasKey('form_id', $form, 'Each result should have form_id');
            $this->assertArrayHasKey('title', $form, 'Each result should have title');
            $this->assertArrayHasKey('count', $form, 'Each result should have count');
        }

        // Find the form with blank title to verify it was replaced.
        $blank_title_found = false;
        foreach ($result as $form) {
            if ($form['form_id'] === $form3_id) {
                $this->assertEquals('Blank Form', $form['title'], 'Empty title should be replaced with "Blank Form"');
                $blank_title_found = true;
                break;
            }
        }
        $this->assertTrue($blank_title_found, 'Form with blank title should be in results');

        // Test with limit.
        $result_limited = Helper::get_forms_with_entry_counts(strtotime('-7 days'), 2);
        $this->assertCount(2, $result_limited, 'Should respect the limit parameter');

        // Test without sorting.
        $result_unsorted = Helper::get_forms_with_entry_counts(strtotime('-7 days'), 0, false);
        $this->assertGreaterThanOrEqual(3, count($result_unsorted), 'Should return all forms when sort is false');

        // Clean up.
        wp_delete_post($form1_id, true);
        wp_delete_post($form2_id, true);
        wp_delete_post($form3_id, true);
        wp_delete_post($draft_form_id, true);

        // After cleanup, our forms should no longer appear.
        $result_after = Helper::get_forms_with_entry_counts(strtotime('-7 days'));
        $remaining_ids = array_column($result_after, 'form_id');
        $this->assertNotContains($form1_id, $remaining_ids, 'Deleted form should not appear');
        $this->assertNotContains($form2_id, $remaining_ids, 'Deleted form should not appear');
    }

    /**
     * Test get_forms_with_entry_counts sorting behavior.
     *
     * @since 1.9.1
     */
    public function test_get_forms_with_entry_counts_sorting() {
        // Skip test if SRFM_FORMS_POST_TYPE is not defined.
        if ( ! defined( 'SRFM_FORMS_POST_TYPE' ) ) {
            $this->markTestSkipped( 'SRFM_FORMS_POST_TYPE constant is not defined' );
        }

        // Create multiple forms to test sorting.
        $form_ids = [];
        for ($i = 1; $i <= 3; $i++) {
            $form_ids[] = wp_insert_post([
                'post_type' => SRFM_FORMS_POST_TYPE,
                'post_status' => 'publish',
                'post_title' => 'Form ' . $i
            ]);
        }

        // Test that results are returned (even if all counts are 0).
        $result = Helper::get_forms_with_entry_counts(strtotime('-7 days'));

        $this->assertGreaterThanOrEqual(3, count($result), 'Should return at least our 3 published forms');

        // Verify our form IDs are in the results.
        $result_form_ids = array_column($result, 'form_id');
        foreach ($form_ids as $fid) {
            $this->assertContains($fid, $result_form_ids, 'Our created form should appear in results');
        }

        // Clean up.
        foreach ($form_ids as $form_id) {
            wp_delete_post($form_id, true);
        }
    }

    /**
     * Test the is_valid_form method to validate form IDs.
     */
    public function test_is_valid_form() {
        // Case 1: Empty form ID
        $this->assertFalse(Helper::is_valid_form(''), 'Empty form ID should be invalid');

        // Case 2: Non-numeric form ID
        $this->assertFalse(Helper::is_valid_form('abc'), 'Non-numeric form ID should be invalid');

        // Case 3: Non-existent post ID
        $this->assertFalse(Helper::is_valid_form(999999), 'Non-existent form ID should be invalid');

        // Define post type constant if not already defined
        if (!defined('SRFM_FORMS_POST_TYPE')) {
            define('SRFM_FORMS_POST_TYPE', 'sureform');
        }

        // Case 4: Create a post with wrong post type
        $invalid_post_id = wp_insert_post([
            'post_title'  => 'Invalid Type',
            'post_type'   => 'post',
            'post_status' => 'publish',
        ]);
        $this->assertFalse(Helper::is_valid_form($invalid_post_id), 'Wrong post type should be invalid');

        // Case 5: Create a valid SureForms form post
        $valid_form_id = wp_insert_post([
            'post_title'  => 'Valid SureForm',
            'post_type'   => SRFM_FORMS_POST_TYPE,
            'post_status' => 'publish',
        ]);
        $this->assertTrue(Helper::is_valid_form($valid_form_id), 'Valid SureForms form ID should return true');

        // Case 6: Numeric string form ID
        $this->assertTrue(Helper::is_valid_form((string) $valid_form_id), 'String numeric form ID should return true');
    }

    public function test_get_timestamp_from_string_returns_valid_timestamp() {
        $result = Helper::get_timestamp_from_string('2025-12-31', '10', '30', 'AM');
        $this->assertIsInt($result);
        $this->assertGreaterThan(0, $result);
    }

    /**
     * Test get_block_name_from_field method.
     */
    public function test_get_block_name_from_field() {
        // Test case 1: Standard field name with -lbl-
        $field_name = 'srfm-input-fe439fd2-lbl-RnVsbCBOYW1l-full-name';
        $expected = 'srfm-input';
        $result = Helper::get_block_name_from_field($field_name);
        $this->assertEquals($expected, $result);

        // Test case 2: Email field
        $field_name = 'srfm-email-abc123-lbl-RW1haWw-email';
        $expected = 'srfm-email';
        $result = Helper::get_block_name_from_field($field_name);
        $this->assertEquals($expected, $result);

        // Test case 3: Field name without -lbl- (edge case)
        $field_name = 'srfm-textarea-12345-field-name';
        $expected = 'srfm-textarea';
        $result = Helper::get_block_name_from_field($field_name);
        $this->assertEquals($expected, $result);
    }

    // =================== Tests for generate_unique_id() function ===================
    // Note: generate_unique_id is a static method in SRFM\Inc\Helper class

    public function testGenerateUniqueIdReturnsString() {
        // Test that generate_unique_id returns a string
        // We call the Helper static method directly with a mock class
        $id = \SRFM\Inc\Helper::generate_unique_id(Mock_Empty_Table::class);

        $this->assertIsString($id);
        $this->assertNotEmpty($id);
    }

    public function testGenerateUniqueIdLength() {
        // Test that the generated ID has the expected length
        // bin2hex(random_bytes(8)) should produce 16 characters
        $id = \SRFM\Inc\Helper::generate_unique_id(Mock_Empty_Table::class);

        $this->assertEquals(16, strlen($id));
    }

    public function testGenerateUniqueIdFormat() {
        // Test that the generated ID contains only hexadecimal characters
        $id = \SRFM\Inc\Helper::generate_unique_id(Mock_Empty_Table::class);

        $this->assertMatchesRegularExpression('/^[a-f0-9]+$/', $id);
    }

    public function testGenerateUniqueIdUniqueness() {
        // Test that multiple calls generate different IDs
        $id1 = \SRFM\Inc\Helper::generate_unique_id(Mock_Empty_Table::class);
        $id2 = \SRFM\Inc\Helper::generate_unique_id(Mock_Empty_Table::class);

        $this->assertNotEquals($id1, $id2);
    }

    public function testGenerateUniqueIdMultipleCallsUnique() {
        // Test uniqueness across multiple iterations
        $ids = [];
        $iterations = 100;

        for ($i = 0; $i < $iterations; $i++) {
            $id = \SRFM\Inc\Helper::generate_unique_id(Mock_Empty_Table::class);
            $this->assertNotContains($id, $ids, "Duplicate ID generated: $id");
            $ids[] = $id;
        }

        $this->assertCount($iterations, array_unique($ids));
    }

    public function testGenerateUniqueIdConsistentLength() {
        // Test that all generated IDs have consistent length
        $expectedLength = 16;

        for ($i = 0; $i < 50; $i++) {
            $id = \SRFM\Inc\Helper::generate_unique_id(Mock_Empty_Table::class);
            $this->assertEquals($expectedLength, strlen($id), "ID length mismatch on iteration $i: $id");
        }
    }

    public function testGenerateUniqueIdValidHexChars() {
        // Test that all characters are valid hexadecimal
        $validHexChars = '0123456789abcdef';

        for ($i = 0; $i < 10; $i++) {
            $id = \SRFM\Inc\Helper::generate_unique_id(Mock_Empty_Table::class);

            for ($j = 0; $j < strlen($id); $j++) {
                $char = $id[$j];
                $this->assertStringContainsString($char, $validHexChars, "Invalid hex character '$char' in ID: $id");
            }
        }
    }

    public function testGenerateUniqueIdNoUppercase() {
        // Test that generated IDs contain no uppercase letters
        for ($i = 0; $i < 20; $i++) {
            $id = \SRFM\Inc\Helper::generate_unique_id(Mock_Empty_Table::class);
            $this->assertEquals(strtolower($id), $id, "ID contains uppercase characters: $id");
        }
    }

    public function testGenerateUniqueIdPerformance() {
        // Test that ID generation is performant
        $startTime = microtime(true);

        for ($i = 0; $i < 1000; $i++) {
            \SRFM\Inc\Helper::generate_unique_id(Mock_Empty_Table::class);
        }

        $endTime = microtime(true);
        $executionTime = $endTime - $startTime;

        // Should generate 1000 IDs in less than 1 second
        $this->assertLessThan(1.0, $executionTime, "ID generation is too slow: {$executionTime}s for 1000 IDs");
    }

    public function testGenerateUniqueIdRandomness() {
        // Test that the function generates random IDs with high entropy
        $ids = [];

        for ($i = 0; $i < 100; $i++) {
            $ids[] = \SRFM\Inc\Helper::generate_unique_id(Mock_Empty_Table::class);
        }

        // Calculate character frequency to ensure randomness
        $charCounts = array_fill_keys(str_split('0123456789abcdef'), 0);

        foreach ($ids as $id) {
            for ($i = 0; $i < strlen($id); $i++) {
                $charCounts[$id[$i]]++;
            }
        }

        $totalChars = array_sum($charCounts);
        $expectedFrequency = $totalChars / 16; // 16 possible hex characters

        // Each character should appear roughly the same number of times (within 50% variance)
        foreach ($charCounts as $char => $count) {
            $variance = abs($count - $expectedFrequency) / $expectedFrequency;
            $this->assertLessThan(0.5, $variance, "Character '$char' frequency is too far from expected: $count vs $expectedFrequency");
        }
    }

    public function testGenerateUniqueIdNotPredictable() {
        // Test that consecutive IDs don't follow a predictable pattern
        $id1 = \SRFM\Inc\Helper::generate_unique_id(Mock_Empty_Table::class);
        $id2 = \SRFM\Inc\Helper::generate_unique_id(Mock_Empty_Table::class);
        $id3 = \SRFM\Inc\Helper::generate_unique_id(Mock_Empty_Table::class);

        // Calculate hamming distance between consecutive IDs
        $distance12 = $this->calculateHammingDistance($id1, $id2);
        $distance23 = $this->calculateHammingDistance($id2, $id3);

        // Hamming distance should be significant (at least 50% different)
        $this->assertGreaterThan(8, $distance12, "IDs too similar: $id1 vs $id2");
        $this->assertGreaterThan(8, $distance23, "IDs too similar: $id2 vs $id3");
    }

    public function testGenerateUniqueIdThreadSafety() {
        // Test that the function works correctly in concurrent scenarios
        $ids = [];

        // Simulate rapid successive calls
        for ($i = 0; $i < 1000; $i++) {
            $id = \SRFM\Inc\Helper::generate_unique_id(Mock_Empty_Table::class);
            $this->assertNotContains($id, $ids, "Duplicate ID in rapid succession: $id");
            $ids[] = $id;
        }

        $this->assertCount(1000, array_unique($ids));
    }

    /**
     * Helper method to calculate Hamming distance between two strings
     */
    private function calculateHammingDistance($str1, $str2) {
        $distance = 0;
        $length = min(strlen($str1), strlen($str2));
        
        for ($i = 0; $i < $length; $i++) {
            if ($str1[$i] !== $str2[$i]) {
                $distance++;
            }
        }
        
        return $distance;
    }
    /**
     * Test get_rotating_plugin_banner returns false when all plugins are activated.
     */
    public function test_get_rotating_plugin_banner_all_activated() {
        // Mock all plugins as activated
        add_filter('srfm_integrated_plugins', function() {
            return [
                'plugin1' => ['status' => 'Activated'],
                'plugin2' => ['status' => 'Activated'],
            ];
        });

        $result = Helper::get_rotating_plugin_banner();

        $this->assertFalse($result, 'Should return false when all plugins are activated');

        remove_all_filters('srfm_integrated_plugins');
    }

    /**
     * Test get_rotating_plugin_banner initializes correctly on first run.
     */
    public function test_get_rotating_plugin_banner_first_run() {
        // Clear rotation data
        Helper::update_srfm_option('plugin_banner_rotation', []);

        // Mock plugins with some not activated
        add_filter('srfm_integrated_plugins', function() {
            return [
                'plugin1' => ['status' => 'Install', 'title' => 'Plugin 1'],
                'plugin2' => ['status' => 'Install', 'title' => 'Plugin 2'],
            ];
        });

        $result = Helper::get_rotating_plugin_banner();

        // Should return first plugin
        $this->assertIsArray($result, 'Should return an array on first run');
        $this->assertEquals('Install', $result['status'], 'Should return first non-activated plugin');
        $this->assertEquals('Plugin 1', $result['title'], 'Should return Plugin 1 on first run');

        // Check that rotation data was initialized
        $rotation_data = Helper::get_srfm_option('plugin_banner_rotation', []);
        $this->assertNotEmpty($rotation_data, 'Rotation data should be initialized');
        $this->assertEquals(0, $rotation_data['plugin_index'], 'Should start at index 0');

        remove_all_filters('srfm_integrated_plugins');
    }

    /**
     * Test get_rotating_plugin_banner rotates after 2 days.
     */
    public function test_get_rotating_plugin_banner_rotation() {
        // Mock plugins
        add_filter('srfm_integrated_plugins', function() {
            return [
                'plugin1' => ['status' => 'Install', 'title' => 'Plugin 1'],
                'plugin2' => ['status' => 'Install', 'title' => 'Plugin 2'],
                'plugin3' => ['status' => 'Install', 'title' => 'Plugin 3'],
            ];
        });

        // Set rotation data to 3 days ago (more than 2 days)
        $three_days_ago = time() - (3 * DAY_IN_SECONDS);
        Helper::update_srfm_option('plugin_banner_rotation', [
            'last_rotation_date' => $three_days_ago,
            'plugin_index' => 0,
        ]);

        $result = Helper::get_rotating_plugin_banner();

        // Should rotate to next plugin (index 1)
        $this->assertIsArray($result, 'Should return an array');
        $this->assertEquals('Plugin 2', $result['title'], 'Should rotate to Plugin 2 after 2 days');

        // Check rotation data was updated
        $rotation_data = Helper::get_srfm_option('plugin_banner_rotation', []);
        $this->assertEquals(1, $rotation_data['plugin_index'], 'Plugin index should be 1');

        remove_all_filters('srfm_integrated_plugins');
    }

    /**
     * Test get_rotating_plugin_banner shows same plugin within 2 days.
     */
    public function test_get_rotating_plugin_banner_no_rotation_within_2_days() {
        // Mock plugins
        add_filter('srfm_integrated_plugins', function() {
            return [
                'plugin1' => ['status' => 'Install', 'title' => 'Plugin 1'],
                'plugin2' => ['status' => 'Install', 'title' => 'Plugin 2'],
            ];
        });

        // Set rotation data to 1 day ago (less than 2 days)
        $one_day_ago = time() - DAY_IN_SECONDS;
        Helper::update_srfm_option('plugin_banner_rotation', [
            'last_rotation_date' => $one_day_ago,
            'plugin_index' => 0,
        ]);

        $result = Helper::get_rotating_plugin_banner();

        // Should still show same plugin
        $this->assertIsArray($result, 'Should return an array');
        $this->assertEquals('Plugin 1', $result['title'], 'Should show same plugin within 2 days');

        // Check rotation data was NOT updated
        $rotation_data = Helper::get_srfm_option('plugin_banner_rotation', []);
        $this->assertEquals(0, $rotation_data['plugin_index'], 'Plugin index should still be 0');

        remove_all_filters('srfm_integrated_plugins');
    }

    /**
     * Test get_rotating_plugin_banner cycles back to first plugin after reaching the end.
     */
    public function test_get_rotating_plugin_banner_cycles_back() {
        // Mock 2 plugins
        add_filter('srfm_integrated_plugins', function() {
            return [
                'plugin1' => ['status' => 'Install', 'title' => 'Plugin 1'],
                'plugin2' => ['status' => 'Install', 'title' => 'Plugin 2'],
            ];
        });

        // Set to last plugin (index 1, which is the last of 2 plugins)
        // and 3 days ago to trigger rotation
        $three_days_ago = time() - (3 * DAY_IN_SECONDS);
        Helper::update_srfm_option('plugin_banner_rotation', [
            'last_rotation_date' => $three_days_ago,
            'plugin_index' => 1,
        ]);

        $result = Helper::get_rotating_plugin_banner();

        // Should cycle back to first plugin (index 0)
        $this->assertIsArray($result, 'Should return an array');
        $this->assertEquals('Plugin 1', $result['title'], 'Should cycle back to Plugin 1');

        // Check rotation data cycles back to 0
        $rotation_data = Helper::get_srfm_option('plugin_banner_rotation', []);
        $this->assertEquals(0, $rotation_data['plugin_index'], 'Plugin index should cycle back to 0');

        remove_all_filters('srfm_integrated_plugins');
    }

    /**
     * Test get_rotating_plugin_banner only shows non-activated plugins.
     */
    public function test_get_rotating_plugin_banner_filters_activated() {
        // Clear rotation data
        Helper::update_srfm_option('plugin_banner_rotation', []);

        // Mock plugins with mixed statuses
        add_filter('srfm_integrated_plugins', function() {
            return [
                'plugin1' => ['status' => 'Activated', 'title' => 'Plugin 1'],
                'plugin2' => ['status' => 'Install', 'title' => 'Plugin 2'],
                'plugin3' => ['status' => 'Installed', 'title' => 'Plugin 3'],
                'plugin4' => ['status' => 'Activated', 'title' => 'Plugin 4'],
            ];
        });

        $result = Helper::get_rotating_plugin_banner();

        // Should return first non-activated plugin (Plugin 2)
        $this->assertIsArray($result, 'Should return an array');
        $this->assertEquals('Plugin 2', $result['title'], 'Should only show non-activated plugins');

        remove_all_filters('srfm_integrated_plugins');
    }

    /**
     * Test get_rotating_plugin_banner continues showing plugin for full 2 days.
     */
    public function test_get_rotating_plugin_banner_full_duration() {
        // Mock 3 plugins
        add_filter('srfm_integrated_plugins', function() {
            return [
                'plugin1' => ['status' => 'Install', 'title' => 'Plugin 1'],
                'plugin2' => ['status' => 'Install', 'title' => 'Plugin 2'],
                'plugin3' => ['status' => 'Install', 'title' => 'Plugin 3'],
            ];
        });

        // Set to plugin at index 2 with 1 day passed (less than 2)
        $one_day_ago = time() - DAY_IN_SECONDS;
        Helper::update_srfm_option('plugin_banner_rotation', [
            'last_rotation_date' => $one_day_ago,
            'plugin_index' => 2,
        ]);

        $result = Helper::get_rotating_plugin_banner();

        // Should still show same plugin
        $this->assertIsArray($result, 'Should return an array');
        $this->assertEquals('Plugin 3', $result['title'], 'Should show plugin for full 2 days');

        // Plugin index should remain the same
        $rotation_data = Helper::get_srfm_option('plugin_banner_rotation', []);
        $this->assertEquals(2, $rotation_data['plugin_index'], 'Plugin index should remain at 2');

        remove_all_filters('srfm_integrated_plugins');
    }

    /**
     * Test get_rotating_plugin_banner handles index bounds correctly.
     */
    public function test_get_rotating_plugin_banner_bounds_check() {
        // Mock plugins
        add_filter('srfm_integrated_plugins', function() {
            return [
                'plugin1' => ['status' => 'Install', 'title' => 'Plugin 1'],
                'plugin2' => ['status' => 'Install', 'title' => 'Plugin 2'],
            ];
        });

        // Set index out of bounds (higher than available plugins)
        Helper::update_srfm_option('plugin_banner_rotation', [
            'last_rotation_date' => time(),
            'plugin_index' => 5, // Out of bounds
        ]);

        $result = Helper::get_rotating_plugin_banner();

        // Should reset to first plugin (index 0)
        $this->assertIsArray($result, 'Should return an array');
        $this->assertEquals('Plugin 1', $result['title'], 'Should reset to first plugin when index out of bounds');

        remove_all_filters('srfm_integrated_plugins');
    }

    // ─── sanitize_css_value ──────────────────────────────────────

    /**
     * Test that safe color values pass through unchanged.
     */
    public function test_sanitize_css_value_preserves_hex_colors() {
        $this->assertSame( '#FF0000', Helper::sanitize_css_value( '#FF0000' ) );
        $this->assertSame( '#333', Helper::sanitize_css_value( '#333' ) );
    }

    /**
     * Test that rgb/rgba/hsl/hsla values pass through unchanged.
     */
    public function test_sanitize_css_value_preserves_safe_css_functions() {
        $this->assertSame( 'rgb(255, 0, 0)', Helper::sanitize_css_value( 'rgb(255, 0, 0)' ) );
        $this->assertSame( 'rgba(0, 0, 0, 0.5)', Helper::sanitize_css_value( 'rgba(0, 0, 0, 0.5)' ) );
        $this->assertSame( 'hsl(120, 100%, 50%)', Helper::sanitize_css_value( 'hsl(120, 100%, 50%)' ) );
        $this->assertSame( 'hsla(120, 100%, 50%, 0.3)', Helper::sanitize_css_value( 'hsla(120, 100%, 50%, 0.3)' ) );
    }

    /**
     * Test that CSS gradients pass through unchanged.
     */
    public function test_sanitize_css_value_preserves_gradients() {
        $this->assertSame(
            'linear-gradient(90deg, #000 0%, #fff 100%)',
            Helper::sanitize_css_value( 'linear-gradient(90deg, #000 0%, #fff 100%)' )
        );
    }

    /**
     * Test that dangerous characters are stripped.
     */
    public function test_sanitize_css_value_strips_dangerous_characters() {
        $this->assertSame( 'red', Helper::sanitize_css_value( 'red}' ) );
        $this->assertSame( 'red', Helper::sanitize_css_value( 'red{' ) );
        $this->assertSame( 'red', Helper::sanitize_css_value( 'red;' ) );
        $this->assertSame( 'red', Helper::sanitize_css_value( 'red<' ) );
        $this->assertSame( 'red', Helper::sanitize_css_value( 'red>' ) );
        $this->assertSame( 'red', Helper::sanitize_css_value( "red'" ) );
        $this->assertSame( 'red', Helper::sanitize_css_value( 'red"' ) );
        $this->assertSame( 'red', Helper::sanitize_css_value( 'red`' ) );
        $this->assertSame( 'red', Helper::sanitize_css_value( 'red\\' ) );
    }

    /**
     * Test that dangerous CSS functions are neutralized.
     */
    public function test_sanitize_css_value_removes_dangerous_functions() {
        $this->assertSame( '(https://evil.com/image.png)', Helper::sanitize_css_value( 'url(https://evil.com/image.png)' ) );
        $this->assertSame( '(alert(1))', Helper::sanitize_css_value( 'expression(alert(1))' ) );
        $this->assertSame( '(evil.css)', Helper::sanitize_css_value( 'import(evil.css)' ) );
        $this->assertSame( '(:void)', Helper::sanitize_css_value( 'javascript(:void)' ) );
    }

    /**
     * Test that the result never contains a CSS comment marker.
     */
    public function test_sanitize_css_value_neutralizes_comment_markers() {
        foreach ( [ 'red/*', 'red/;*', 'red//**', 'red*//*/', 'red*;/' ] as $value ) {
            $sanitized = Helper::sanitize_css_value( $value );
            $this->assertStringNotContainsString( '/*', $sanitized, $value );
            $this->assertStringNotContainsString( '*/', $sanitized, $value );
        }
        $this->assertSame(
            'calc( var( --srfm-dropdown-padding-right ) + 20px )',
            Helper::sanitize_css_value( 'calc( var( --srfm-dropdown-padding-right ) + 20px )' )
        );
        $this->assertSame( 'hsl( from #fff h s l / 0.05 )', Helper::sanitize_css_value( 'hsl( from #fff h s l / 0.05 )' ) );
    }

    /**
     * Test that non-string values are handled gracefully.
     */
    public function test_sanitize_css_value_handles_non_string_values() {
        $this->assertSame( '42', Helper::sanitize_css_value( 42 ) );
        $this->assertSame( '', Helper::sanitize_css_value( null ) );
        $this->assertSame( '', Helper::sanitize_css_value( [] ) );
    }

    /**
     * Test CSS injection attempt via property breakout.
     */
    public function test_sanitize_css_value_prevents_css_injection() {
        // Attempt to break out of a property value and inject a new rule.
        $this->assertSame( 'red  body  background: black ', Helper::sanitize_css_value( 'red; } body { background: black }' ) );
    }

    /**
     * get_css_url_value() returns one url() token, or 'none'.
     *
     * @dataProvider css_url_value_cases
     *
     * @param mixed  $url      Input URL.
     * @param string $expected Expected CSS value.
     */
    public function test_get_css_url_value( $url, $expected ) {
        $this->assertSame( $expected, Helper::get_css_url_value( $url ) );
    }

    /**
     * Keys count, and a value counts as text whatever its key says.
     */
    public function test_is_request_too_costly() {
        $costly = str_repeat( '%0', 20000 );
        $this->assertTrue( Helper::is_request_too_costly( [ 'a' => $costly ] ) );
        $this->assertTrue( Helper::is_request_too_costly( [ $costly => 'a' ] ) );
        $this->assertTrue( Helper::is_request_too_costly( [ 'srfm-textarea-x-lbl-y' => $costly ] ) );
        $this->assertFalse( Helper::is_request_too_costly( [ 'token' => 'abc', 'description' => str_repeat( 'Save 20% & more. ', 5000 ) ] ) );
        $this->assertFalse( Helper::is_request_too_costly( 'not an array' ) );
    }

    /**
     * The limit can be filtered, and an unusable value keeps the default.
     */
    public function test_get_max_sanitize_cost() {
        $this->assertSame( Helper::MAX_SANITIZE_COST, Helper::get_max_sanitize_cost() );
        foreach ( [ [ 5, 5 ], [ '7', 7 ], [ 'x', Helper::MAX_SANITIZE_COST ], [ [], Helper::MAX_SANITIZE_COST ] ] as [ $value, $expected ] ) {
            $callback = static fn() => $value;
            add_filter( 'srfm_max_sanitize_cost', $callback );
            $this->assertSame( $expected, Helper::get_max_sanitize_cost() );
            remove_filter( 'srfm_max_sanitize_cost', $callback );
        }
    }

    /**
     * Cases for test_get_css_url_value().
     *
     * @return array<string, array{0: mixed, 1: string}>
     */
    public function css_url_value_cases() {
        return [
            'plain url'           => [ 'https://example.test/a.png', 'url(https://example.test/a.png)' ],
            'token terminators'   => [ "https://example.test/a.png);inset:0;--x:('", 'url(https://example.test/a.png%29%3Binset:0%3B--x:%28%27)' ],
            'quotes, backslash, whitespace' => [ "https://example.test/a b\"\\\n.png", 'url(https://example.test/a%20b.png)' ],
            'rejected scheme'     => [ 'javascript:alert(1)', 'none' ],
            'empty'               => [ '', 'none' ],
            'null'                => [ null, 'none' ],
            'array'               => [ [ 'https://example.test/a.png' ], 'none' ],
        ];
    }

    public function test_get_integer_value_numeric() {
        $this->assertSame( 42, Helper::get_integer_value( 42 ) );
        $this->assertSame( 3, Helper::get_integer_value( 3.14 ) );
        $this->assertSame( 0, Helper::get_integer_value( '0' ) );
        $this->assertSame( 10, Helper::get_integer_value( '10' ) );
    }

    public function test_get_integer_value_string() {
        $this->assertSame( 10, Helper::get_integer_value( ' 10 ' ) );
        $this->assertSame( 0, Helper::get_integer_value( 'abc' ) );
        $this->assertSame( 255, Helper::get_integer_value( 'FF', 16 ) );
    }

    public function test_get_integer_value_non_numeric_non_string() {
        $this->assertSame( 0, Helper::get_integer_value( null ) );
        $this->assertSame( 0, Helper::get_integer_value( [] ) );
        $this->assertSame( 0, Helper::get_integer_value( new stdClass() ) );
        $this->assertSame( 0, Helper::get_integer_value( false ) );
    }

    public function test_get_array_value_with_array() {
        $input = [ 'a', 'b' ];
        $this->assertSame( $input, Helper::get_array_value( $input ) );
    }

    public function test_get_array_value_with_null() {
        $this->assertSame( [], Helper::get_array_value( null ) );
    }

    public function test_get_array_value_with_scalar() {
        $result = Helper::get_array_value( 'hello' );
        $this->assertIsArray( $result );
        $this->assertSame( [ 'hello' ], $result );
    }

    public function test_get_field_type_from_key() {
        $this->assertEquals( 'input', Helper::get_field_type_from_key( 'srfm-input-fe439fd2-lbl-RnVsbCBOYW1l-full-name' ) );
        $this->assertEquals( 'email', Helper::get_field_type_from_key( 'srfm-email-abc123-lbl-RW1haWw-email' ) );
        $this->assertEquals( '', Helper::get_field_type_from_key( 'no-label-key' ) );
        $this->assertEquals( '', Helper::get_field_type_from_key( '' ) );
    }

    public function test_sanitize_number_numeric() {
        $this->assertEquals( '42', Helper::sanitize_number( 42 ) );
        $this->assertEquals( '3.14', Helper::sanitize_number( '3.14' ) );
        $this->assertEquals( '1,000', Helper::sanitize_number( '1,000' ) );
    }

    public function test_sanitize_number_non_numeric() {
        $result = Helper::sanitize_number( 'abc' );
        $this->assertIsString( $result );
        $this->assertEquals( 'abc', $result );
    }

    public function test_sanitize_by_field_type_empty() {
        $this->assertSame( [], Helper::sanitize_by_field_type( [] ) );
        $this->assertSame( [], Helper::sanitize_by_field_type( '' ) );
    }

    public function test_sanitize_by_field_type_with_data() {
        $form_data = [
            'srfm-email-abc-lbl-test-email' => 'john@example.com',
            'srfm-input-abc-lbl-test-name'  => 'John Doe',
        ];
        $result = Helper::sanitize_by_field_type( $form_data );
        $this->assertIsArray( $result );
        $this->assertCount( 2, $result );
        $this->assertEquals( 'john@example.com', $result['srfm-email-abc-lbl-test-email'] );
    }

    /**
     * Text is estimated as it reads once its entities are decoded, since stored values are decoded.
     */
    public function test_get_sanitize_cost_counts_encoded_characters() {
        $plain = Helper::get_sanitize_cost( [ 'any-key' => str_repeat( '%4', 500 ) . str_repeat( '1', 500 ) ] );

        foreach ( [ '&#37;', '&#x25;', '&percnt;', '&amp;#37;', '&amp;amp;#37;', '&#38;#37;', '&#x26;#37;' ] as $percent ) {
            $encoded = [ 'any-key' => str_repeat( $percent . '4', 500 ) . str_repeat( '1', 500 ) ];
            $this->assertGreaterThanOrEqual( $plain, Helper::get_sanitize_cost( $encoded ), $percent );
        }

        // Without PCRE's JIT the pattern gives up on so long a run. The value is never free, whether it is read or not.
        $this->assertGreaterThan( 0, Helper::get_sanitize_cost( [ 'any-key' => '&' . str_repeat( 'amp;', 500000 ) . '#37;4' ] ) );

        $this->assertEquals( 0, Helper::get_sanitize_cost( [ 'any-key' => 'Fish &amp; chips, 5&#37; off &copy; 2026 R&D' ] ) );
    }

    public function test_get_sanitize_cost() {
        $this->assertSame( 0, Helper::get_sanitize_cost( 'not an array' ) );
        $this->assertSame( 0, Helper::get_sanitize_cost( [ 'a' => null, 'b' => 5, 'c' => true, 'd' => '' ] ) );
        $this->assertSame( 0, Helper::get_sanitize_cost( [ 'a' => str_repeat( 'plain text ', 1000 ) ] ) );

        // Text: a percent sign, script or style tag weighs twelve, any other tag an eighth.
        $this->assertEquals( ( 12 + 1 / 8 ) * 6, Helper::get_sanitize_cost( [ 'any-key' => '<a%b&c' ] ) );
        $this->assertEquals( ( 12 + 1 / 8 ) * 8, Helper::get_sanitize_cost( [ 'any-key' => '<SCRIPT>' ] ) );
        // A percent sign in prose is free, and percent codes count up to the number of different ones.
        $this->assertEquals( 0, Helper::get_sanitize_cost( [ 'any-key' => '5% off, 10%, 20%.' ] ) );
        $this->assertEquals( 12 * 484 * 3000, Helper::get_sanitize_cost( [ 'any-key' => str_repeat( '%41', 1000 ) ] ) );
        // Percent signs that only become codes when something after them is removed all count.
        $this->assertEquals( 12 * 1000 * 3000, Helper::get_sanitize_cost( [ 'any-key' => str_repeat( '%4', 1000 ) . str_repeat( '1', 1000 ) ] ) );

        // Textarea: tags and encoded tags, with base64 data counted at an eighth of its length.
        $key = 'srfm-textarea-abc-lbl-x';
        $this->assertEquals( 6, Helper::get_sanitize_cost( [ $key => '<a%b&c' ] ) );
        $this->assertEquals( 2 * 12, Helper::get_sanitize_cost( [ $key => '&lt;&amp;lt;' ] ) );
        $this->assertEquals( 7 + 800 / 8, Helper::get_sanitize_cost( [ $key => '<img "' . ';base64,' . str_repeat( 'A', 792 ) . '"' ] ) );
        $this->assertEquals( 2000 ** 2, Helper::get_sanitize_cost( [ $key => 'a' . str_repeat( ' ', 2000 ) ] ) );
        $this->assertEquals( 2000 ** 2, Helper::get_sanitize_cost( [ $key => 'a' . str_repeat( '\\', 2000 ) ] ) );
        $this->assertEquals( 2000 + 2000 ** 2 / 20, Helper::get_sanitize_cost( [ $key => '<' . str_repeat( 'a', 1999 ) ] ) );
        $this->assertEquals( 10 + 2000 * 3 * 10, Helper::get_sanitize_cost( [ $key => '<!-- \\\\\\ \\' ] ) );
        $this->assertEquals( 3000 * 2, Helper::get_sanitize_cost( [ $key => 'wp:a "b"' ] ) );

        // Values add up, at any depth and under numeric keys.
        $this->assertEquals( 2 * ( 12 + 1 / 8 ) * 6, Helper::get_sanitize_cost( [ '<a%b&c', 'rows' => [ [ 'k' => '<a%b&c' ] ] ] ) );
    }

    public function test_decode_block_attribute() {
        $this->assertEquals( '', Helper::decode_block_attribute( '' ) );
        $encoded = 'test\\u002d\\u002dvalue';
        $this->assertEquals( 'test--value', Helper::decode_block_attribute( $encoded ) );
        $encoded2 = '\\u003cdiv\\u003e';
        $this->assertEquals( '<div>', Helper::decode_block_attribute( $encoded2 ) );
        $encoded3 = 'a \\u0026 b';
        $this->assertEquals( 'a & b', Helper::decode_block_attribute( $encoded3 ) );
    }

    public function test_generate_slug_unique() {
        $slugs = [ 'contact', 'email' ];
        $this->assertEquals( 'name', Helper::generate_slug( 'name', $slugs ) );
    }

    public function test_generate_slug_duplicate() {
        $slugs = [ 'contact', 'email' ];
        $this->assertEquals( 'contact-1', Helper::generate_slug( 'contact', $slugs ) );
    }

    public function test_generate_slug_multiple_duplicates() {
        $slugs = [ 'contact', 'contact-1', 'contact-2' ];
        $this->assertEquals( 'contact-3', Helper::generate_slug( 'contact', $slugs ) );
    }

    public function test_encode_json() {
        $data = [ 'key' => 'value', 'path' => '/some/path' ];
        $result = Helper::encode_json( $data );
        $this->assertIsString( $result );
        $this->assertStringContainsString( '/some/path', $result );
        $this->assertStringNotContainsString( '\/', $result );
    }

    public function test_encode_svg() {
        $svg = '<svg><path d="M0 0"/></svg>';
        $result = Helper::encode_svg( $svg );
        $this->assertStringStartsWith( 'data:image/svg+xml;base64,', $result );
        $decoded = base64_decode( str_replace( 'data:image/svg+xml;base64,', '', $result ) );
        $this->assertEquals( $svg, $decoded );
    }

    public function test_get_css_vars_returns_all_sizes_when_null() {
        $result = Helper::get_css_vars( null );
        $this->assertIsArray( $result );
        $this->assertArrayHasKey( 'small', $result );
        $this->assertArrayHasKey( 'medium', $result );
        $this->assertArrayHasKey( 'large', $result );
    }

    public function test_get_css_vars_returns_small_for_small() {
        $result = Helper::get_css_vars( 'small' );
        $this->assertIsArray( $result );
        $this->assertArrayHasKey( '--srfm-input-height', $result );
        $this->assertEquals( '40px', $result['--srfm-input-height'] );
    }

    public function test_get_css_vars_returns_merged_for_large() {
        $result = Helper::get_css_vars( 'large' );
        $this->assertIsArray( $result );
        $this->assertEquals( '48px', $result['--srfm-input-height'] );
    }

    public function test_get_sureforms_blocks_returns_array() {
        $result = Helper::get_sureforms_blocks();
        $this->assertIsArray( $result );
        $this->assertContains( 'srfm/input', $result );
        $this->assertContains( 'srfm/email', $result );
        $this->assertContains( 'srfm/submit', $result );
    }

    public function test_get_srfm_option_and_update() {
        Helper::update_srfm_option( 'test_key_phpunit', 'test_value' );
        $this->assertEquals( 'test_value', Helper::get_srfm_option( 'test_key_phpunit' ) );
        $this->assertNull( Helper::get_srfm_option( 'nonexistent_key_phpunit' ) );
        $this->assertEquals( 'fallback', Helper::get_srfm_option( 'nonexistent_key_phpunit', 'fallback' ) );
    }

    public function test_get_wp_file_types() {
        $result = Helper::get_wp_file_types();
        $this->assertIsArray( $result );
        $this->assertArrayHasKey( 'formats', $result );
        $this->assertArrayHasKey( 'maxsize', $result );
        $this->assertIsArray( $result['formats'] );
        $this->assertNotEmpty( $result['formats'] );
    }

    public function test_map_slug_to_submission_data_empty() {
        $this->assertSame( [], Helper::map_slug_to_submission_data( [] ) );
    }

    public function test_map_slug_to_submission_data_filters_non_lbl_keys() {
        $data = [
            'form-id'                                              => '123',
            'srfm-input-abc-lbl-TmFtZQ-name'                      => 'John',
        ];
        $result = Helper::map_slug_to_submission_data( $data );
        $this->assertArrayHasKey( 'name', $result );
        $this->assertArrayNotHasKey( 'form-id', $result );
    }

    /**
     * Test validate_date with valid and invalid date strings.
     */
    public function test_validate_date() {
        // Valid dates.
        $this->assertTrue( Helper::validate_date( '2025-01-01' ) );
        $this->assertTrue( Helper::validate_date( '2024-02-29' ) ); // Leap year.
        $this->assertTrue( Helper::validate_date( '2000-12-31' ) );
        $this->assertTrue( Helper::validate_date( '1999-06-15' ) );

        // Invalid dates.
        $this->assertFalse( Helper::validate_date( '2025-13-01' ) ); // Invalid month.
        $this->assertFalse( Helper::validate_date( '2025-00-01' ) ); // Zero month.
        $this->assertFalse( Helper::validate_date( '2023-02-29' ) ); // Non-leap year.
        $this->assertFalse( Helper::validate_date( '2025-04-31' ) ); // April has 30 days.
        $this->assertFalse( Helper::validate_date( 'not-a-date' ) );
        $this->assertFalse( Helper::validate_date( '' ) );
        $this->assertFalse( Helper::validate_date( '01-01-2025' ) ); // Wrong format (d-m-Y).
        $this->assertFalse( Helper::validate_date( '2025/01/01' ) ); // Wrong separator.
        $this->assertFalse( Helper::validate_date( '2025-1-1' ) );   // Missing leading zeros.
    }

    /**
     * Test map_slug_to_submission_data decodes rawurlencode'd array values.
     */
    public function test_map_slug_to_submission_data_decodes_upload_urls() {
        $data = [
            'srfm-upload-abc123-lbl-upload-files' => [
                rawurlencode( 'https://example.com/uploads/my file.jpg' ),
                rawurlencode( 'https://example.com/uploads/image (1).png' ),
            ],
        ];
        $result = Helper::map_slug_to_submission_data( $data );
        $this->assertArrayHasKey( 'files', $result );
        $this->assertIsArray( $result['files'] );
        $this->assertSame( 'https://example.com/uploads/my file.jpg', $result['files'][0] );
        $this->assertSame( 'https://example.com/uploads/image (1).png', $result['files'][1] );
    }

    /**
     * Test get_boolean_value returns true for truthy values.
     */
    public function test_get_boolean_value() {
        $this->assertTrue( Helper::get_boolean_value( true ) );
        $this->assertTrue( Helper::get_boolean_value( 1 ) );
        $this->assertTrue( Helper::get_boolean_value( 'yes' ) );
        $this->assertTrue( Helper::get_boolean_value( [ 'item' ] ) );

        $this->assertFalse( Helper::get_boolean_value( false ) );
        $this->assertFalse( Helper::get_boolean_value( 0 ) );
        $this->assertFalse( Helper::get_boolean_value( '' ) );
        $this->assertFalse( Helper::get_boolean_value( [] ) );
        $this->assertFalse( Helper::get_boolean_value( null ) );
    }

    /**
     * Test disable_style_attr_parsing returns array.
     */
    public function test_disable_style_attr_parsing() {
        $result = Helper::disable_style_attr_parsing( [ 'color', 'background' ] );
        $this->assertIsArray( $result );
    }

    /**
     * Test sanitize_by_type returns sanitized string for string input.
     */
    public function test_sanitize_by_type_string() {
        $this->assertSame( 'hello world', Helper::sanitize_by_type( 'hello world' ) );
    }

    /**
     * Test sanitize_by_type strips HTML tags from strings.
     */
    public function test_sanitize_by_type_strips_html() {
        // sanitize_text_field() drops a <script> element wholesale - tags and the
        // code between them - rather than unwrapping it, so the payload is gone.
        $this->assertSame( 'test', Helper::sanitize_by_type( '<script>alert("xss")</script>test' ) );
    }

    /**
     * Test sanitize_by_type preserves boolean values.
     */
    public function test_sanitize_by_type_boolean() {
        $this->assertTrue( Helper::sanitize_by_type( true ) );
        $this->assertFalse( Helper::sanitize_by_type( false ) );
    }

    /**
     * Test sanitize_by_type preserves integer values.
     */
    public function test_sanitize_by_type_integer() {
        $this->assertSame( 42, Helper::sanitize_by_type( 42 ) );
        $this->assertSame( 0, Helper::sanitize_by_type( 0 ) );
        $this->assertSame( -5, Helper::sanitize_by_type( -5 ) );
    }

    /**
     * Test sanitize_by_type preserves float values.
     */
    public function test_sanitize_by_type_float() {
        $this->assertSame( 3.14, Helper::sanitize_by_type( 3.14 ) );
        $this->assertSame( 0.0, Helper::sanitize_by_type( 0.0 ) );
    }

    /**
     * Test sanitize_by_type returns empty string for null.
     */
    public function test_sanitize_by_type_null() {
        $this->assertSame( '', Helper::sanitize_by_type( null ) );
    }

    /**
     * Test sanitize_by_type recursively sanitizes arrays.
     */
    public function test_sanitize_by_type_array() {
        $input = [
            'name'    => '<b>John</b>',
            'age'     => 30,
            'active'  => true,
            'score'   => 9.5,
        ];

        $result = Helper::sanitize_by_type( $input );

        $this->assertSame( 'John', $result['name'] );
        $this->assertSame( 30, $result['age'] );
        $this->assertTrue( $result['active'] );
        $this->assertSame( 9.5, $result['score'] );
    }

    /**
     * Test sanitize_by_type handles nested arrays.
     */
    public function test_sanitize_by_type_nested_array() {
        $input = [
            'level1' => [
                'level2' => [
                    'value' => '<img onerror=alert(1)>clean',
                ],
            ],
        ];

        $result = Helper::sanitize_by_type( $input );

        $this->assertSame( 'clean', $result['level1']['level2']['value'] );
    }

    /**
     * Test sanitize_by_type sanitizes array keys.
     */
    public function test_sanitize_by_type_sanitizes_keys() {
        $input = [
            '<script>key</script>' => 'value',
        ];

        $result = Helper::sanitize_by_type( $input );

        // Keys go through sanitize_text_field() too, and a whole <script> element
        // sanitizes to '' - so the hostile key survives as an empty one, never as
        // the markup that was submitted.
        $this->assertArrayNotHasKey( '<script>key</script>', $result );
        $this->assertArrayHasKey( '', $result );
        $this->assertSame( 'value', $result[''] );
    }

    /**
     * M1: Test sanitize_by_type truncates deeply nested arrays at depth 10.
     */
    public function test_sanitize_by_type_depth_limit() {
        // Build a 15-level deep nested array.
        $value = 'deep_value';
        for ( $i = 0; $i < 15; $i++ ) {
            $value = [ 'nested' => $value ];
        }

        $result = Helper::sanitize_by_type( $value );

        // The guard is `$depth > 10`, and the outermost array is handled at depth 0,
        // so levels 0-10 survive as arrays - 11 of them - and the twelfth is cut.
        $current = $result;
        $levels  = 0;
        while ( is_array( $current ) ) {
            $this->assertArrayHasKey( 'nested', $current, "Expected 'nested' at depth {$levels}" );
            $current = $current['nested'];
            $levels++;
        }

        $this->assertSame( 11, $levels, 'Nesting should be truncated after 11 array levels.' );
        $this->assertSame( '', $current, 'The truncated tail should be an empty string.' );
    }

    /**
     * Test generate_unique_block_slug with a Latin label uses the label.
     */
    public function test_generate_unique_block_slug_latin_label() {
        $block = [
            'blockName' => 'srfm/input',
            'attrs'     => [ 'label' => 'Full Name' ],
        ];
        $slug = Helper::generate_unique_block_slug( $block, [], '' );
        $this->assertEquals( 'full-name', $slug );
    }

    /**
     * Test generate_unique_block_slug with non-Latin label falls back to block name.
     */
    public function test_generate_unique_block_slug_non_latin_label() {
        $block = [
            'blockName' => 'srfm/input',
            'attrs'     => [ 'label' => 'フリガナ' ],
        ];
        $slug = Helper::generate_unique_block_slug( $block, [], '' );
        // Non-Latin label produces percent-encoded slug, so it should fall back to block name.
        $this->assertStringNotContainsString( '%', $slug );
        $this->assertEquals( 'input', $slug );
    }

    /**
     * Test generate_unique_block_slug with non-Latin label and existing slugs appends counter.
     */
    public function test_generate_unique_block_slug_non_latin_duplicate() {
        $block = [
            'blockName' => 'srfm/input',
            'attrs'     => [ 'label' => '名前' ],
        ];
        $slug = Helper::generate_unique_block_slug( $block, [ 'input' ], '' );
        $this->assertEquals( 'input-1', $slug );
    }

    /**
     * Test generate_unique_block_slug with empty label uses block name.
     */
    public function test_generate_unique_block_slug_empty_label() {
        $block = [
            'blockName' => 'srfm/email',
            'attrs'     => [ 'label' => '' ],
        ];
        // With no label the block name is the slug source, and sanitize_title()
        // turns the namespace separator into a hyphen.
        $slug = Helper::generate_unique_block_slug( $block, [], '' );
        $this->assertEquals( 'srfm-email', $slug );
    }

    /**
     * Test generate_unique_block_slug with prefix prepends it.
     */
    public function test_generate_unique_block_slug_with_prefix() {
        $block = [
            'blockName' => 'srfm/input',
            'attrs'     => [ 'label' => 'City' ],
        ];
        $slug = Helper::generate_unique_block_slug( $block, [], 'address' );
        $this->assertEquals( 'address-city', $slug );
    }

    // --- srfm_base64_json_encode ---

    /**
     * Test srfm_base64_json_encode encodes valid array data.
     */
    public function test_srfm_base64_json_encode_valid_array() {
        $data   = [ 'key' => 'value', 'num' => 42 ];
        $result = Helper::srfm_base64_json_encode( $data );

        $this->assertNotEmpty( $result );
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
        $decoded = json_decode( base64_decode( $result ), true );
        $this->assertEquals( $data, $decoded );
    }

    /**
     * Test srfm_base64_json_encode returns empty string for empty data.
     */
    public function test_srfm_base64_json_encode_empty_data() {
        $this->assertSame( '', Helper::srfm_base64_json_encode( [] ) );
        $this->assertSame( '', Helper::srfm_base64_json_encode( '' ) );
        $this->assertSame( '', Helper::srfm_base64_json_encode( null ) );
    }

    /**
     * Test srfm_base64_json_encode returns empty string for non-array data.
     */
    public function test_srfm_base64_json_encode_non_array() {
        $this->assertSame( '', Helper::srfm_base64_json_encode( 'string' ) );
        $this->assertSame( '', Helper::srfm_base64_json_encode( 123 ) );
    }

    // --- get_visitor_ip ---

    /**
     * Test get_visitor_ip returns REMOTE_ADDR when no proxy headers are set.
     */
    public function test_get_visitor_ip_from_remote_addr() {
        $this->clear_ip_server_vars();
        $_SERVER['REMOTE_ADDR'] = '203.0.113.45';

        $this->assertEquals( '203.0.113.45', Helper::get_visitor_ip() );
    }

    /**
     * Without an opt-in, forwarded headers are never read: REMOTE_ADDR wins.
     */
    public function test_get_visitor_ip_ignores_forwarded_headers_by_default() {
        $this->clear_ip_server_vars();
        $_SERVER['HTTP_CLIENT_IP']        = '198.51.100.10';
        $_SERVER['HTTP_X_FORWARDED_FOR']  = '198.51.100.11, 70.41.3.18';
        $_SERVER['HTTP_X_REAL_IP']        = '198.51.100.12';
        $_SERVER['HTTP_X_FORWARDED']      = '198.51.100.13';
        $_SERVER['HTTP_FORWARDED_FOR']    = '198.51.100.14';
        $_SERVER['HTTP_FORWARDED']        = '198.51.100.15';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.16';
        $_SERVER['REMOTE_ADDR']           = '203.0.113.45';

        try {
            $this->assertSame( '203.0.113.45', Helper::get_visitor_ip() );
        } finally {
            $this->clear_ip_server_vars();
        }
    }

    /**
     * With no opt-in and no REMOTE_ADDR, a forwarded header alone yields ''.
     */
    public function test_get_visitor_ip_forwarded_only_without_opt_in_returns_empty() {
        $this->clear_ip_server_vars();
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.10';

        try {
            $this->assertSame( '', Helper::get_visitor_ip() );
        } finally {
            $this->clear_ip_server_vars();
        }
    }

    /**
     * An opted-in header resolves to its right-most visitor address, trimmed:
     * entries to its left were sent by the client.
     */
    public function test_get_visitor_ip_reads_trusted_header_right_most_value() {
        $this->clear_ip_server_vars();
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '  198.51.100.10 , 70.41.3.18, 150.172.238.178';
        $_SERVER['REMOTE_ADDR']          = '203.0.113.45';
        $trust                           = $this->trust_proxy_headers( [ 'HTTP_X_FORWARDED_FOR' ] );

        try {
            $this->assertSame( '150.172.238.178', Helper::get_visitor_ip() );
        } finally {
            remove_filter( 'srfm_trusted_proxy_headers', $trust );
            $this->clear_ip_server_vars();
        }
    }

    /**
     * Trusted headers are tried in the order listed; the first valid value wins.
     */
    public function test_get_visitor_ip_trusted_headers_in_listed_order() {
        $this->clear_ip_server_vars();
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.16';
        $_SERVER['HTTP_X_FORWARDED_FOR']  = '198.51.100.11';
        $_SERVER['REMOTE_ADDR']           = '203.0.113.45';
        $trust                            = $this->trust_proxy_headers( [ 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR' ] );

        try {
            $this->assertSame( '198.51.100.16', Helper::get_visitor_ip() );

            $_SERVER['HTTP_CF_CONNECTING_IP'] = 'not-an-ip';
            $this->assertSame( '198.51.100.11', Helper::get_visitor_ip(), 'An invalid first header falls through to the next listed one.' );
        } finally {
            remove_filter( 'srfm_trusted_proxy_headers', $trust );
            $this->clear_ip_server_vars();
        }
    }

    /**
     * Only listed headers are read; an unlisted spoofable header stays ignored.
     */
    public function test_get_visitor_ip_does_not_read_unlisted_headers() {
        $this->clear_ip_server_vars();
        $_SERVER['HTTP_CLIENT_IP'] = '198.51.100.10';
        $_SERVER['REMOTE_ADDR']    = '203.0.113.45';
        $trust                     = $this->trust_proxy_headers( [ 'HTTP_CF_CONNECTING_IP' ] );

        try {
            $this->assertSame( '203.0.113.45', Helper::get_visitor_ip() );
        } finally {
            remove_filter( 'srfm_trusted_proxy_headers', $trust );
            $this->clear_ip_server_vars();
        }
    }

    /**
     * Invalid, empty or non-string trusted header values fall back to REMOTE_ADDR.
     *
     * @dataProvider provide_invalid_forwarded_values
     *
     * @param mixed $value Header value.
     */
    public function test_get_visitor_ip_invalid_trusted_value_falls_back_to_remote_addr( $value ) {
        $this->clear_ip_server_vars();
        $_SERVER['HTTP_X_FORWARDED_FOR'] = $value;
        $_SERVER['REMOTE_ADDR']          = '203.0.113.45';
        $trust                           = $this->trust_proxy_headers( [ 'HTTP_X_FORWARDED_FOR' ] );

        try {
            $this->assertSame( '203.0.113.45', Helper::get_visitor_ip() );
        } finally {
            remove_filter( 'srfm_trusted_proxy_headers', $trust );
            $this->clear_ip_server_vars();
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function provide_invalid_forwarded_values() {
        return [
            'not an ip'           => [ 'not-an-ip' ],
            'empty string'        => [ '' ],
            'only commas'         => [ ',,' ],
            'invalid last value'  => [ '198.51.100.10, not-an-ip' ],
            'array'               => [ [ '198.51.100.10' ] ],
            'integer'             => [ 3325256704 ],
            'null'                => [ null ],
        ];
    }

    /**
     * A filter result that is not an array, or holds non-string entries, trusts nothing.
     *
     * @dataProvider provide_malformed_trusted_header_lists
     *
     * @param mixed $headers Filter return value.
     */
    public function test_get_visitor_ip_malformed_trusted_list_trusts_nothing( $headers ) {
        $this->clear_ip_server_vars();
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.10';
        $_SERVER['REMOTE_ADDR']          = '203.0.113.45';
        $trust                           = $this->trust_proxy_headers( $headers );

        try {
            $this->assertSame( '203.0.113.45', Helper::get_visitor_ip() );
        } finally {
            remove_filter( 'srfm_trusted_proxy_headers', $trust );
            $this->clear_ip_server_vars();
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function provide_malformed_trusted_header_lists() {
        return [
            'string'               => [ 'HTTP_X_FORWARDED_FOR' ],
            'true'                 => [ true ],
            'null'                 => [ null ],
            'non-string entries'   => [ [ 123, null, true, [ 'HTTP_X_FORWARDED_FOR' ] ] ],
            'empty array'          => [ [] ],
        ];
    }

    /**
     * Non-string entries are skipped individually; valid string entries beside them still apply.
     */
    public function test_get_visitor_ip_skips_non_string_entries_but_reads_valid_siblings() {
        $this->clear_ip_server_vars();
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.10';
        $_SERVER['REMOTE_ADDR']          = '203.0.113.45';
        $trust                           = $this->trust_proxy_headers( [ 123, null, 'HTTP_X_FORWARDED_FOR' ] );

        try {
            $this->assertSame( '198.51.100.10', Helper::get_visitor_ip() );
        } finally {
            remove_filter( 'srfm_trusted_proxy_headers', $trust );
            $this->clear_ip_server_vars();
        }
    }

    /**
     * The filter is shared with Pro, which also lists CDN country headers in it. A
     * listed header holding a country code is not an IP and is skipped.
     */
    public function test_get_visitor_ip_skips_listed_country_header() {
        $this->clear_ip_server_vars();
        $_SERVER['HTTP_CF_IPCOUNTRY']     = 'PL';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.16';
        $_SERVER['REMOTE_ADDR']           = '203.0.113.45';
        $trust                            = $this->trust_proxy_headers( [ 'HTTP_CF_IPCOUNTRY', 'HTTP_CF_CONNECTING_IP' ] );

        try {
            $this->assertSame( '198.51.100.16', Helper::get_visitor_ip() );
        } finally {
            remove_filter( 'srfm_trusted_proxy_headers', $trust );
            unset( $_SERVER['HTTP_CF_IPCOUNTRY'] );
            $this->clear_ip_server_vars();
        }
    }

    /**
     * Without any opt-in, a connection from a Cloudflare edge or a private/loopback
     * proxy resolves to the client its headers name; any other connection keeps
     * REMOTE_ADDR, whatever headers it sends.
     *
     * @dataProvider provide_proxy_connections
     *
     * @param string               $remote_addr REMOTE_ADDR.
     * @param array<string,string> $headers     $_SERVER header values.
     * @param string               $expected    Resolved IP.
     */
    public function test_get_visitor_ip_reads_proxy_headers_only_from_proxy_connections( $remote_addr, $headers, $expected ) {
        $this->clear_ip_server_vars();
        $_SERVER['REMOTE_ADDR'] = $remote_addr;
        foreach ( $headers as $key => $value ) {
            $_SERVER[ $key ] = $value;
        }

        try {
            $this->assertSame( $expected, Helper::get_visitor_ip() );
        } finally {
            $this->clear_ip_server_vars();
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function provide_proxy_connections() {
        $spoof = [
            'HTTP_CF_CONNECTING_IP' => '198.51.100.16',
            'HTTP_X_FORWARDED_FOR'  => '198.51.100.11',
            'HTTP_X_REAL_IP'        => '198.51.100.12',
        ];

        return [
            'cloudflare ipv4 edge'                  => [ '104.16.0.1', [ 'HTTP_CF_CONNECTING_IP' => '198.51.100.16' ], '198.51.100.16' ],
            'cloudflare ipv6 edge'                  => [ '2606:4700::1', [ 'HTTP_CF_CONNECTING_IP' => '2001:db8::7' ], '2001:db8::7' ],
            'cloudflare edge as ipv4-mapped ipv6'   => [ '::ffff:104.16.0.1', [ 'HTTP_CF_CONNECTING_IP' => '198.51.100.16' ], '198.51.100.16' ],
            'cloudflare edge naming a cf address'   => [ '104.16.0.1', [ 'HTTP_CF_CONNECTING_IP' => '104.16.0.9', 'HTTP_X_FORWARDED_FOR' => '198.51.100.11, 104.16.0.9' ], '104.16.0.9' ],
            'cloudflare edge, worker client'        => [ '172.68.1.1', [ 'HTTP_CF_CONNECTING_IP' => '2a06:98c0:3600::103', 'HTTP_X_FORWARDED_FOR' => '9.9.9.9, 2a06:98c0:3600::103' ], '2a06:98c0:3600::103' ],
            'cloudflare edge, xff without cf header'=> [ '104.16.0.1', [ 'HTTP_X_FORWARDED_FOR' => '9.9.9.9' ], '104.16.0.1' ],
            'cloudflare edge, invalid cf header'    => [ '104.16.0.1', [ 'HTTP_CF_CONNECTING_IP' => 'bogus', 'HTTP_X_FORWARDED_FOR' => '9.9.9.9' ], '104.16.0.1' ],
            'cloudflare edge, header missing'       => [ '104.16.0.1', [], '104.16.0.1' ],
            'address just outside cloudflare range' => [ '104.28.0.1', $spoof, '104.28.0.1' ],
            'public peer'                           => [ '203.0.113.45', $spoof, '203.0.113.45' ],
            'public peer as ipv4-mapped ipv6'       => [ '::ffff:203.0.113.45', $spoof, '203.0.113.45' ],
            'private peer, client-prepended entry'  => [ '10.0.0.2', [ 'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 198.51.100.20' ], '198.51.100.20' ],
            'private peer, internal hop appended'   => [ '10.0.0.2', [ 'HTTP_X_FORWARDED_FOR' => '198.51.100.20, 10.0.0.5' ], '198.51.100.20' ],
            'private peer behind cloudflare'        => [ '10.0.0.2', [ 'HTTP_CF_CONNECTING_IP' => '198.51.100.20', 'HTTP_X_FORWARDED_FOR' => '9.9.9.9, 198.51.100.20, 162.158.1.1' ], '198.51.100.20' ],
            'private peer, cf hop without header'   => [ '10.0.0.2', [ 'HTTP_X_FORWARDED_FOR' => '9.9.9.9, 162.158.1.1' ], '162.158.1.1' ],
            'private peer, worker hop in xff'       => [ '10.0.0.2', [ 'HTTP_X_FORWARDED_FOR' => '9.9.9.9, 2a06:98c0:3600::103' ], '2a06:98c0:3600::103' ],
            'private peer, only internal entries'   => [ '10.0.0.2', [ 'HTTP_X_FORWARDED_FOR' => '192.168.1.50, 10.0.0.5' ], '192.168.1.50' ],
            'private peer ignores cf header'        => [ '10.0.0.2', [ 'HTTP_CF_CONNECTING_IP' => '198.51.100.16' ], '10.0.0.2' ],
            'private peer, invalid last entry'      => [ '10.0.0.2', [ 'HTTP_X_FORWARDED_FOR' => '198.51.100.20, bogus' ], '10.0.0.2' ],
            'loopback peer, x-real-ip only'         => [ '127.0.0.1', [ 'HTTP_X_REAL_IP' => '198.51.100.12' ], '198.51.100.12' ],
            'ipv6 loopback peer'                    => [ '::1', [ 'HTTP_X_FORWARDED_FOR' => '2001:db8::9' ], '2001:db8::9' ],
            'private peer, no headers'              => [ '10.0.0.2', [], '10.0.0.2' ],
        ];
    }

    /**
     * A proxy that sets only X-Real-IP passes a client's X-Forwarded-For through; once
     * the site lists HTTP_X_REAL_IP in srfm_trusted_proxy_headers, X-Real-IP decides.
     */
    public function test_get_visitor_ip_x_real_ip_only_proxy_with_opt_in() {
        $this->clear_ip_server_vars();
        $_SERVER['REMOTE_ADDR']          = '10.0.0.2';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '9.9.9.9';
        $_SERVER['HTTP_X_REAL_IP']       = '198.51.100.7';
        $trust                           = $this->trust_proxy_headers( [ 'HTTP_X_REAL_IP' ] );

        try {
            $this->assertSame( '198.51.100.7', Helper::get_visitor_ip() );
        } finally {
            remove_filter( 'srfm_trusted_proxy_headers', $trust );
            $this->clear_ip_server_vars();
        }
    }

    /**
     * Addresses listed by srfm_trusted_proxies are proxy hops: a peer in a listed range
     * has its X-Forwarded-For read, and a listed address in X-Forwarded-For is skipped,
     * so a CDN in front of a load balancer resolves to the visitor. Unlisted, the CDN's
     * public address is the client.
     *
     * @dataProvider provide_trusted_proxy_ranges
     *
     * @param mixed                $ranges      srfm_trusted_proxies value; null adds no filter.
     * @param string               $remote_addr REMOTE_ADDR.
     * @param array<string,string> $headers     $_SERVER header values.
     * @param string               $expected    Resolved IP.
     */
    public function test_get_visitor_ip_skips_trusted_proxy_ranges( $ranges, $remote_addr, $headers, $expected ) {
        $this->clear_ip_server_vars();
        $_SERVER['REMOTE_ADDR'] = $remote_addr;
        foreach ( $headers as $key => $value ) {
            $_SERVER[ $key ] = $value;
        }
        $filter = static function () use ( $ranges ) {
            return $ranges;
        };
        if ( null !== $ranges ) {
            add_filter( 'srfm_trusted_proxies', $filter );
        }

        try {
            $this->assertSame( $expected, Helper::get_visitor_ip() );
        } finally {
            remove_filter( 'srfm_trusted_proxies', $filter );
            $this->clear_ip_server_vars();
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function provide_trusted_proxy_ranges() {
        $alb_xff = [ 'HTTP_X_FORWARDED_FOR' => '9.9.9.9, 198.51.100.7, 54.239.1.1' ];

        return [
            'cdn behind load balancer, unlisted'   => [ null, '10.0.0.2', $alb_xff, '54.239.1.1' ],
            'cdn behind load balancer, cidr'       => [ [ '54.239.0.0/16' ], '10.0.0.2', $alb_xff, '198.51.100.7' ],
            'cdn behind load balancer, single ip'  => [ [ '54.239.1.1' ], '10.0.0.2', $alb_xff, '198.51.100.7' ],
            'cdn as peer, unlisted'                => [ null, '54.239.1.1', [ 'HTTP_X_FORWARDED_FOR' => '9.9.9.9, 198.51.100.7' ], '54.239.1.1' ],
            'cdn as peer, listed'                  => [ [ '54.239.0.0/16' ], '54.239.1.1', [ 'HTTP_X_FORWARDED_FOR' => '9.9.9.9, 198.51.100.7' ], '198.51.100.7' ],
            'ipv6 cdn as peer, listed'             => [ [ '2600:9000::/28' ], '2600:9000::1', [ 'HTTP_X_FORWARDED_FOR' => '2001:db8::7' ], '2001:db8::7' ],
            'only listed hops in xff'              => [ [ '54.239.0.0/16' ], '10.0.0.2', [ 'HTTP_X_FORWARDED_FOR' => '54.239.1.1' ], '10.0.0.2' ],
            'malformed entries ignored'            => [ [ 'bogus', '54.239.0.0/99', 42, '', '54.239.0.0/16' ], '10.0.0.2', $alb_xff, '198.51.100.7' ],
            'not an array'                         => [ '54.239.0.0/16', '10.0.0.2', $alb_xff, '54.239.1.1' ],
            'public peer outside listed range'     => [ [ '54.239.0.0/16' ], '203.0.113.45', [ 'HTTP_X_FORWARDED_FOR' => '9.9.9.9' ], '203.0.113.45' ],
        ];
    }

    /**
     * Test get_visitor_ip returns empty string when no IP is available.
     */
    public function test_get_visitor_ip_returns_empty_when_unavailable() {
        $this->clear_ip_server_vars();

        $this->assertSame( '', Helper::get_visitor_ip() );
    }

    /**
     * An invalid REMOTE_ADDR yields '' rather than an unvalidated value.
     */
    public function test_get_visitor_ip_invalid_remote_addr_returns_empty() {
        $this->clear_ip_server_vars();
        $_SERVER['REMOTE_ADDR'] = 'not-an-ip';

        try {
            $this->assertSame( '', Helper::get_visitor_ip() );
        } finally {
            $this->clear_ip_server_vars();
        }
    }

    /**
     * The srfm_visitor_ip filter still runs on the resolved address.
     */
    public function test_get_visitor_ip_applies_visitor_ip_filter_after_resolution() {
        $this->clear_ip_server_vars();
        $_SERVER['REMOTE_ADDR'] = '203.0.113.45';
        $seen                   = null;
        $filter                 = static function ( $ip ) use ( &$seen ) {
            $seen = $ip;
            return '8.8.8.8';
        };
        add_filter( 'srfm_visitor_ip', $filter );

        try {
            $this->assertSame( '8.8.8.8', Helper::get_visitor_ip() );
            $this->assertSame( '203.0.113.45', $seen );
        } finally {
            remove_filter( 'srfm_visitor_ip', $filter );
            $this->clear_ip_server_vars();
        }
    }

    // --- get_geo_country ---

    /**
     * Test get_geo_country prefers a CDN-provided country header and never
     * makes an outbound API call when one is present.
     */
    public function test_get_geo_country_prefers_cdn_header() {
        $this->clear_geo_server_vars();
        $_SERVER['HTTP_CF_IPCOUNTRY'] = 'DE';

        $requests = 0;
        $stub     = static function () use ( &$requests ) {
            $requests++;
            return new \WP_Error( 'unexpected', 'No HTTP request expected.' );
        };
        add_filter( 'pre_http_request', $stub );

        $this->assertSame( 'de', Helper::get_geo_country() );
        $this->assertSame( 0, $requests, 'A CDN header must short-circuit the API call.' );

        remove_filter( 'pre_http_request', $stub );
        $this->clear_geo_server_vars();
    }

    /**
     * Test get_geo_country rejects Cloudflare's 'XX' (unknown) placeholder and
     * returns the fallback when the visitor IP is private/loopback.
     */
    public function test_get_geo_country_rejects_cdn_placeholder_and_falls_back() {
        $this->clear_geo_server_vars();
        $_SERVER['HTTP_CF_IPCOUNTRY'] = 'XX';
        $_SERVER['REMOTE_ADDR']       = '127.0.0.1'; // Private IP → no API call.

        $this->assertSame( 'us', Helper::get_geo_country() );
        $this->assertSame( 'in', Helper::get_geo_country( 'in' ) );

        $this->clear_geo_server_vars();
    }

    /**
     * Test the srfm_cdn_country filter can short-circuit detection before the
     * geo API fallback.
     */
    public function test_get_geo_country_uses_cdn_country_filter() {
        $this->clear_geo_server_vars();

        $filter = static function () {
            return 'fr';
        };
        add_filter( 'srfm_cdn_country', $filter );

        $this->assertSame( 'fr', Helper::get_geo_country() );

        remove_filter( 'srfm_cdn_country', $filter );
        $this->clear_geo_server_vars();
    }

    /**
     * Test get_geo_country resolves the country via the IP API and caches the
     * result in a transient so a second lookup makes no further request.
     */
    public function test_get_geo_country_resolves_via_api_and_caches() {
        $this->clear_geo_server_vars();
        $_SERVER['REMOTE_ADDR'] = '203.0.113.77';
        delete_transient( 'srfm_geo_v2_' . md5( '203.0.113.77' ) );

        $requests = 0;
        $url      = '';
        $stub     = static function ( $pre, $args, $request_url ) use ( &$requests, &$url ) {
            $requests++;
            $url = $request_url;
            return [
                'headers'  => [],
                'body'     => (string) wp_json_encode(
                    [
                        'ip'      => '203.0.113.77',
                        'country' => 'IN',
                    ]
                ),
                'response' => [
                    'code'    => 200,
                    'message' => 'OK',
                ],
            ];
        };
        add_filter( 'pre_http_request', $stub, 10, 3 );

        $this->assertSame( 'in', Helper::get_geo_country() );
        $this->assertSame( 'in', Helper::get_geo_country(), 'Second lookup must be served from the transient cache.' );
        $this->assertSame( 1, $requests, 'Only the first lookup may hit the API.' );
        $this->assertSame( 'https://api.sureforms.com/geo/?ip=203.0.113.77', $url, 'Lookup must go to the SureForms geo API with the visitor IP.' );

        remove_filter( 'pre_http_request', $stub, 10 );
        delete_transient( 'srfm_geo_v2_' . md5( '203.0.113.77' ) );
        $this->clear_geo_server_vars();
    }

    /**
     * Test get_geo_country returns the fallback when the geo API answers with a
     * JSON error body, and caches the failure so the next call does not retry
     * immediately.
     */
    public function test_get_geo_country_falls_back_on_api_error_body() {
        $this->clear_geo_server_vars();
        $_SERVER['REMOTE_ADDR'] = '203.0.113.88';
        delete_transient( 'srfm_geo_v2_' . md5( '203.0.113.88' ) );

        $requests = 0;
        $stub     = static function () use ( &$requests ) {
            $requests++;
            return [
                'headers'  => [],
                'body'     => (string) wp_json_encode(
                    [
                        'error'   => 'invalid_ip',
                        'message' => 'Pass a public IPv4 or IPv6 address as ?ip=.',
                    ]
                ),
                'response' => [
                    'code'    => 400,
                    'message' => 'Bad Request',
                ],
            ];
        };
        add_filter( 'pre_http_request', $stub );

        $this->assertSame( 'us', Helper::get_geo_country() );
        $this->assertSame( 'us', Helper::get_geo_country(), 'Failure must be cached for the failure TTL.' );
        $this->assertSame( 1, $requests, 'A cached failure must not retry the API.' );

        remove_filter( 'pre_http_request', $stub );
        delete_transient( 'srfm_geo_v2_' . md5( '203.0.113.88' ) );
        $this->clear_geo_server_vars();
    }

    /**
     * Test that when a consent plugin reports no 'preferences' consent,
     * get_geo_country makes no outbound call, writes no per-IP transient and
     * does not spend hourly quota — it returns the fallback.
     */
    public function test_get_geo_country_skips_api_without_consent() {
        require_once dirname( __DIR__ ) . '/mock/wp-consent-api.php';
        $this->clear_geo_server_vars();

        $ip = '203.0.113.55';
        $_SERVER['REMOTE_ADDR'] = $ip;
        $cache_key = 'srfm_geo_v2_' . md5( $ip );
        $quota_key = 'srfm_geo_quota_' . gmdate( 'YmdH' );
        delete_transient( $cache_key );
        delete_transient( $quota_key );

        $asked   = [];
        $consent = static function ( $has, $category, $requested_by ) use ( &$asked ) {
            $asked = [ $category, $requested_by ];
            return false;
        };
        add_filter( 'wp_has_consent', $consent, 10, 3 );

        $requests = 0;
        $stub     = static function () use ( &$requests ) {
            $requests++;
            return new \WP_Error( 'unexpected', 'No HTTP request expected without consent.' );
        };
        add_filter( 'pre_http_request', $stub );

        $this->assertSame( 'in', Helper::get_geo_country( 'in' ) );
        $this->assertSame( 0, $requests, 'No outbound call may be made without consent.' );
        $this->assertSame( [ 'preferences', SRFM_BASENAME ], $asked, 'Consent must be checked for the preferences category, as SureForms.' );
        $this->assertFalse( get_transient( $cache_key ), 'No per-IP transient may be written without consent.' );
        $this->assertFalse( get_transient( $quota_key ), 'Hourly quota must not be spent without consent.' );

        remove_filter( 'pre_http_request', $stub );
        remove_filter( 'wp_has_consent', $consent, 10 );
        $this->clear_geo_server_vars();
    }

    /**
     * Test that once the visitor consents, get_geo_country performs the lookup.
     */
    public function test_get_geo_country_calls_api_with_consent() {
        require_once dirname( __DIR__ ) . '/mock/wp-consent-api.php';
        $this->clear_geo_server_vars();

        $ip = '203.0.113.56';
        $_SERVER['REMOTE_ADDR'] = $ip;
        delete_transient( 'srfm_geo_v2_' . md5( $ip ) );

        add_filter( 'wp_has_consent', '__return_true' );

        $requests = 0;
        $stub     = static function () use ( &$requests ) {
            $requests++;
            return [
                'headers'  => [],
                'body'     => (string) wp_json_encode( [ 'country' => 'DE' ] ),
                'response' => [
                    'code'    => 200,
                    'message' => 'OK',
                ],
            ];
        };
        add_filter( 'pre_http_request', $stub );

        $this->assertSame( 'de', Helper::get_geo_country() );
        $this->assertSame( 1, $requests );

        remove_filter( 'pre_http_request', $stub );
        remove_filter( 'wp_has_consent', '__return_true' );
        delete_transient( 'srfm_geo_v2_' . md5( $ip ) );
        $this->clear_geo_server_vars();
    }

    /**
     * Test has_geo_consent follows the WP Consent API answer for 'preferences'.
     */
    public function test_has_geo_consent() {
        require_once dirname( __DIR__ ) . '/mock/wp-consent-api.php';

        $this->assertTrue( Helper::has_geo_consent() );

        add_filter( 'wp_has_consent', '__return_false' );
        $denied = Helper::has_geo_consent();
        remove_filter( 'wp_has_consent', '__return_false' );

        $this->assertFalse( $denied );
    }

    /**
     * Test the suggested privacy policy text is registered on admin_init and
     * names the geolocation service.
     */
    public function test_add_privacy_policy_content() {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';

        $loader = \SRFM\Plugin_Loader::get_instance();
        $this->assertNotFalse( has_action( 'admin_init', [ $loader, 'add_privacy_policy_content' ] ) );

        // Core accepts the text only in wp-admin, once admin_init has run.
        global $wp_actions;
        $fired                    = $wp_actions['admin_init'] ?? 0;
        $wp_actions['admin_init'] = 1;
        set_current_screen( 'dashboard' );
        $loader->add_privacy_policy_content();
        unset( $GLOBALS['current_screen'] );
        $wp_actions['admin_init'] = $fired;

        $property = new \ReflectionProperty( 'WP_Privacy_Policy_Content', 'policy_content' );
        $property->setAccessible( true );
        $texts = wp_list_pluck( $property->getValue(), 'policy_text', 'plugin_name' );

        $this->assertArrayHasKey( 'SureForms', $texts );
        $this->assertStringContainsString( 'api.sureforms.com', $texts['SureForms'] );
    }

    /**
     * Test SureForms declares WP Consent API support, so consent plugins do not
     * flag it as non-compliant.
     */
    public function test_registers_with_wp_consent_api() {
        $this->assertTrue( (bool) apply_filters( 'wp_consent_api_registered_' . SRFM_BASENAME, false ) );
    }

    /**
     * Test that when the hourly outbound cap is already reached, get_geo_country
     * returns the fallback WITHOUT making a request and WITHOUT writing a per-IP
     * transient (so spoofed IPs can't churn the cache past the cap).
     */
    public function test_get_geo_country_cap_reached_does_not_cache_fallback() {
        $this->clear_geo_server_vars();

        $ip        = '203.0.113.99';
        $ip_filter = static function () use ( $ip ) {
            return $ip;
        };
        add_filter( 'srfm_visitor_ip', $ip_filter );

        // Saturate the hourly quota counter.
        $quota_key = 'srfm_geo_quota_' . gmdate( 'YmdH' );
        set_transient( $quota_key, 40, HOUR_IN_SECONDS );

        $cache_key = 'srfm_geo_v2_' . md5( $ip );
        delete_transient( $cache_key );

        $requests = 0;
        $stub     = static function () use ( &$requests ) {
            $requests++;
            return new \WP_Error( 'unexpected', 'No HTTP request expected when capped.' );
        };
        add_filter( 'pre_http_request', $stub );

        $this->assertSame( 'us', Helper::get_geo_country( 'us' ) );
        $this->assertSame( 0, $requests, 'No outbound call may be made once the cap is reached.' );
        $this->assertFalse(
            get_transient( $cache_key ),
            'The cap-reached branch must not write a per-IP transient.'
        );

        remove_filter( 'pre_http_request', $stub );
        remove_filter( 'srfm_visitor_ip', $ip_filter );
        delete_transient( $quota_key );
        $this->clear_geo_server_vars();
    }

    // ---------------------------------------------------------------
    // SRFM-2709: get_sureforms_website_url() UTM behavior
    // ---------------------------------------------------------------

    /**
     * When the caller passes no UTM args, the helper must return a clean
     * site URL with no UTM params added by us. Privacy-policy and other
     * non-tracking callers depend on this.
     */
    public function test_get_sureforms_website_url_no_utm_args_returns_clean_url() {
        $url = Helper::get_sureforms_website_url( 'privacy-policy/' );

        $this->assertStringContainsString( 'privacy-policy/', $url );
        $this->assertStringNotContainsString( 'utm_', $url );
    }

    /**
     * When the caller passes a placement via utm_medium, the helper must
     * fill in the deterministic source/campaign defaults so the final URL
     * carries stable attribution even if BSF_UTM_Analytics has no referer
     * recorded.
     */
    public function test_get_sureforms_website_url_applies_deterministic_defaults_when_utm_medium_passed() {
        $url     = Helper::get_sureforms_website_url( 'pricing', [ 'utm_medium' => 'plugin-list' ] );
        $decoded = html_entity_decode( $url );
        $query   = (string) wp_parse_url( $decoded, PHP_URL_QUERY );
        $args    = [];
        parse_str( $query, $args );

        $this->assertSame( 'sureforms_plugin', $args['utm_source'] ?? null );
        $this->assertSame( 'plugin-list', $args['utm_medium'] ?? null );
        $this->assertSame( 'core_plugin', $args['utm_campaign'] ?? null );
    }

    /**
     * Caller-provided UTM keys must override the deterministic defaults.
     * Without this guarantee any caller wanting custom attribution would
     * have its source silently flipped back to the default.
     */
    public function test_get_sureforms_website_url_caller_keys_win_over_defaults() {
        $url     = Helper::get_sureforms_website_url(
            'pricing',
            [
                'utm_source' => 'custom_source',
                'utm_medium' => 'dashboard-widget',
            ]
        );
        $decoded = html_entity_decode( $url );
        $query   = (string) wp_parse_url( $decoded, PHP_URL_QUERY );
        $args    = [];
        parse_str( $query, $args );

        $this->assertSame( 'custom_source', $args['utm_source'] ?? null, 'Caller-provided utm_source must win over default.' );
        $this->assertSame( 'dashboard-widget', $args['utm_medium'] ?? null );
        $this->assertSame( 'core_plugin', $args['utm_campaign'] ?? null );
    }

    /**
     * The returned URL must be sanitized via esc_url so it is safe to
     * echo into href attributes without further escaping at every call site.
     * esc_url replaces raw `&` separators with the encoded `&amp;` / `&#038;`.
     */
    public function test_get_sureforms_website_url_returns_escaped_url() {
        $url = Helper::get_sureforms_website_url( 'pricing', [ 'utm_medium' => 'plugin-list' ] );

        $this->assertMatchesRegularExpression( '/(&amp;|&#038;)/', $url );
    }

    /**
     * Non-array $utm_args (legacy callers) must be coerced to an empty
     * array rather than triggering a fatal.
     */
    public function test_get_sureforms_website_url_handles_non_array_utm_args() {
        $url = Helper::get_sureforms_website_url( 'pricing', 'not-an-array' );

        $this->assertStringContainsString( 'pricing', $url );
        $this->assertStringNotContainsString( 'utm_', $url );
    }

    /**
     * Clear CDN geo headers and IP-related $_SERVER variables for a clean test state.
     */
    private function clear_geo_server_vars() {
        $this->clear_ip_server_vars();
        unset(
            $_SERVER['HTTP_CF_IPCOUNTRY'],
            $_SERVER['HTTP_CLOUDFRONT_VIEWER_COUNTRY'],
            $_SERVER['GEOIP_COUNTRY_CODE'],
            $_SERVER['HTTP_X_GEO_COUNTRY'],
            $_SERVER['HTTP_X_COUNTRY_CODE']
        );
    }

    /**
     * Register a srfm_trusted_proxy_headers callback returning $headers.
     *
     * @param mixed $headers Filter return value.
     * @return callable The registered callback, for removal.
     */
    private function trust_proxy_headers( $headers ) {
        $callback = static function () use ( $headers ) {
            return $headers;
        };
        add_filter( 'srfm_trusted_proxy_headers', $callback );
        return $callback;
    }

    /**
     * Clear all IP-related $_SERVER variables for a clean test state.
     */
    private function clear_ip_server_vars() {
        unset(
            $_SERVER['HTTP_CF_CONNECTING_IP'],
            $_SERVER['HTTP_CLIENT_IP'],
            $_SERVER['HTTP_X_FORWARDED_FOR'],
            $_SERVER['HTTP_X_REAL_IP'],
            $_SERVER['HTTP_X_FORWARDED'],
            $_SERVER['HTTP_FORWARDED_FOR'],
            $_SERVER['HTTP_FORWARDED'],
            $_SERVER['REMOTE_ADDR']
        );
    }

    /**
     * generate_common_form_markup() must HTML-escape the label so block
     * attribute content cannot inject raw HTML/script into the form markup.
     * Regression guard for the wp_kses_post() -> esc_html() hardening.
     */
    public function test_generate_common_form_markup_escapes_label() {
        $markup = Helper::generate_common_form_markup(
            0,
            'label',
            '<script>alert(1)</script>Full Name',
            'full-name',
            'block123',
            true
        );

        $this->assertIsString( $markup );
        $this->assertStringContainsString( 'srfm-block-label', $markup );
        // Label text is rendered, but the HTML is escaped rather than raw.
        $this->assertStringContainsString( 'Full Name', $markup );
        $this->assertStringContainsString( '&lt;script&gt;', $markup );
        $this->assertStringNotContainsString( '<script>', $markup );
    }

    /**
     * Test sureforms_get_integration returns the expected recommended integrations.
     *
     * Covers the default entry shape, the SureDonation entry leading the banner,
     * status resolution via get_plugin_status(), and the conditional SureRank /
     * UAE branch driven by whether Elementor is installed.
     */
    public function test_sureforms_get_integration() {
        // Case 1: No third-party plugins installed (Elementor absent).
        self::$mock_plugins = [];

        $integrations = Helper::sureforms_get_integration();

        $this->assertIsArray( $integrations );

        // SureDonation must lead the rotating banner (first entry).
        $this->assertSame( 'sure_donation', array_key_first( $integrations ), 'SureDonation should be the first integration.' );

        // Core integrations are always present.
        foreach ( [ 'sure_donation', 'sure_contact', 'sure_mails', 'sure_triggers', 'starter_templates' ] as $key ) {
            $this->assertArrayHasKey( $key, $integrations, "Missing expected integration: {$key}" );
        }

        // Verify the SureDonation entry shape and values.
        $sure_donation = $integrations['sure_donation'];
        $this->assertSame( 'SureDonation', $sure_donation['title'] );
        $this->assertSame( 'suredonation', $sure_donation['slug'] );
        $this->assertSame( 'suredonation/suredonation.php', $sure_donation['path'] );
        $this->assertIsString( $sure_donation['singleLineDescription'] );
        $this->assertIsString( $sure_donation['subtitle'] );
        // Not installed, so status should be "Install".
        $this->assertSame( 'Install', $sure_donation['status'] );
        // Logo is an encoded SVG data URI.
        $this->assertStringStartsWith( 'data:image/svg+xml;base64,', $sure_donation['logo'] );

        // Without Elementor, SureRank is offered and UAE is not.
        $this->assertArrayHasKey( 'sure_rank', $integrations, 'SureRank should be present when Elementor is absent.' );
        $this->assertArrayNotHasKey( 'uae', $integrations, 'UAE should not be present when Elementor is absent.' );

        // Case 2: Elementor installed -> UAE offered instead of SureRank.
        self::$mock_plugins = [
            'elementor/elementor.php' => [ 'Name' => 'Elementor' ],
        ];

        $integrations = Helper::sureforms_get_integration();
        $this->assertArrayHasKey( 'uae', $integrations, 'UAE should be present when Elementor is installed.' );
        $this->assertArrayNotHasKey( 'sure_rank', $integrations, 'SureRank should not be present when Elementor is installed.' );

        // Case 3: The srfm_integrated_plugins filter can mutate the result.
        add_filter( 'srfm_integrated_plugins', static function ( $plugins ) {
            $plugins['custom_integration'] = [ 'title' => 'Custom' ];
            return $plugins;
        } );

        $integrations = Helper::sureforms_get_integration();
        $this->assertArrayHasKey( 'custom_integration', $integrations, 'srfm_integrated_plugins filter should be applied.' );

        remove_all_filters( 'srfm_integrated_plugins' );
        self::$mock_plugins = [];
    }


	/**
	 * encode() is the renamed encrypt(); it base64-encodes with padding stripped and
	 * strips HTML tags first.
	 */
	public function test_encode() {
		$this->assertSame( 'aGVsbG8', Helper::encode( 'hello' ), 'base64 with padding stripped' );
		$this->assertSame( rtrim( base64_encode( 'hello' ), '=' ), Helper::encode( '<b>hello</b>' ), 'HTML tags stripped before encoding' );
		$this->assertSame( '', Helper::encode( '' ), 'empty input returns empty' );
		$this->assertSame( '', Helper::encode( null ), 'non-string input returns empty' );
	}

	/**
	 * decode() reverses encode(), tolerating the stripped padding.
	 */
	public function test_decode() {
		$this->assertSame( 'hello', Helper::decode( 'aGVsbG8' ), 'decodes a padding-stripped value' );
		$this->assertSame( 'hello@world!123', Helper::decode( Helper::encode( 'hello@world!123' ) ), 'round-trips special chars' );
		$this->assertSame( '', Helper::decode( '' ), 'empty input returns empty' );
	}

	/**
	 * The deprecated encrypt()/decrypt() aliases must behave identically to encode()/decode()
	 * so existing callers (and the Pro plugin) keep working.
	 */
	public function test_encrypt_decrypt_aliases_match_encode_decode() {
		foreach ( [ 'hello', 'héllo wörld', 'a-b-c', 'label with spaces' ] as $v ) {
			$this->assertSame( Helper::encode( $v ), Helper::encrypt( $v ), 'encrypt() alias equals encode()' );
			$this->assertSame( Helper::decode( Helper::encode( $v ) ), Helper::decrypt( Helper::encrypt( $v ) ), 'decrypt() alias equals decode()' );
		}
	}

	/**
	 * The deprecated decrypt() alias delegates to decode() unchanged.
	 */
	public function test_decrypt_alias_delegates_to_decode() {
		$this->assertSame( 'hello', Helper::decrypt( 'aGVsbG8' ), 'decodes a padding-stripped value' );
		$this->assertSame( Helper::decode( 'aGVsbG8' ), Helper::decrypt( 'aGVsbG8' ) );
		$this->assertSame( '', Helper::decrypt( '' ), 'empty input returns empty' );
		$this->assertSame( '', Helper::decrypt( null ), 'non-string input returns empty' );

		// Round-trips through the alias pair, and through mixed old/new names.
		$this->assertSame( 'Full Name', Helper::decrypt( Helper::encode( 'Full Name' ) ) );
		$this->assertSame( 'Full Name', Helper::decode( Helper::encrypt( 'Full Name' ) ) );
	}

	/**
	 * fetch_svg() wraps a known icon in the srfm-icon span, merges the extra class and
	 * raw attributes, and degrades to an empty span for an unknown icon.
	 */
	public function test_fetch_svg() {
		$markup = Helper::fetch_svg( 'circle-checked', 'srfm-payment-icon', 'aria-hidden="true"' );

		$this->assertStringContainsString( 'class="srfm-icon srfm-payment-icon"', $markup );
		$this->assertStringContainsString( 'aria-hidden="true"', $markup );
		$this->assertStringContainsString( '<svg', $markup );

		// No class / no attributes still produces the wrapper.
		$this->assertStringContainsString( 'class="srfm-icon"', Helper::fetch_svg( 'circle-checked' ) );

		// Unknown icon: wrapper only, no SVG.
		$unknown = Helper::fetch_svg( 'no-such-icon-12345' );
		$this->assertStringContainsString( 'class="srfm-icon"', $unknown );
		$this->assertStringNotContainsString( '<svg', $unknown );
	}

	/**
	 * The submitting user must survive REST's nonce-less de-authentication.
	 *
	 * Public form endpoints authenticate with the HMAC Submit_Token rather than a
	 * nonce, so `rest_cookie_check_errors()` calls `wp_set_current_user( 0 )` before
	 * dispatch. `get_current_user_id()` therefore returns 0 mid-submission even for a
	 * signed-in visitor, which silently dropped entry attribution and blanked every
	 * `{user_*}` smart tag. This asserts the cookie fallback recovers the identity,
	 * and — just as importantly — that it cannot be spoofed.
	 */
	public function test_get_submitting_user_id() {
		$user_id = wp_insert_user(
			[
				'user_login' => 'srfm_attr_' . wp_rand(),
				'user_pass'  => 'password',
				'user_email' => 'srfm_attr_' . wp_rand() . '@example.com',
				'role'       => 'subscriber',
			]
		);
		$user_id = is_wp_error( $user_id ) ? 0 : (int) $user_id;
		$this->assertGreaterThan( 0, $user_id, 'Test user could not be created.' );

		$original_cookie = $_COOKIE[ LOGGED_IN_COOKIE ] ?? null;

		// Normal (non-REST) context: the current user is authoritative.
		wp_set_current_user( $user_id );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$this->assertSame( $user_id, Helper::get_submitting_user_id(), 'A set current user should be returned as-is.' );

		// Genuinely anonymous: no current user, no cookie.
		wp_set_current_user( 0 );
		$this->assertSame( 0, Helper::get_submitting_user_id(), 'An anonymous submitter must resolve to 0.' );

		// The real case: core reset the current user to 0, but the browser still sent
		// a valid logged_in cookie.
		$expiration = time() + DAY_IN_SECONDS;
		$manager    = \WP_Session_Tokens::get_instance( $user_id );
		$cookie     = wp_generate_auth_cookie( $user_id, $expiration, 'logged_in', $manager->create( $expiration ) );

		$_COOKIE[ LOGGED_IN_COOKIE ] = $cookie;
		wp_set_current_user( 0 );
		$this->assertSame( $user_id, Helper::get_submitting_user_id(), 'A valid logged_in cookie must recover the user.' );

		// Not spoofable: the cookie's HMAC is verified, so a tampered value is nobody.
		$_COOKIE[ LOGGED_IN_COOKIE ] = $cookie . 'tampered';
		$this->assertSame( 0, Helper::get_submitting_user_id(), 'A tampered cookie must not authenticate anyone.' );

		$_COOKIE[ LOGGED_IN_COOKIE ] = 'not-a-cookie-at-all';
		$this->assertSame( 0, Helper::get_submitting_user_id(), 'A malformed cookie must resolve to 0, not error.' );

		if ( null === $original_cookie ) {
			unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		} else {
			$_COOKIE[ LOGGED_IN_COOKIE ] = $original_cookie;
		}
		wp_set_current_user( 0 );
		wp_delete_user( $user_id );
	}

	/**
	 * The shared REST permission gate must deny by default.
	 *
	 * This guards a number of admin REST routes, and it had no test — it surfaced
	 * only because check-test-coverage attributes changed lines to the preceding
	 * function, so adding a method after it flagged the gap. Worth covering on its
	 * own merits: it delegates to current_user_can(), whose default capability is
	 * manage_options, so the failure mode to protect against is it returning true
	 * for someone who should not pass.
	 */
	public function test_get_items_permissions_check() {
		$original = get_current_user_id();

		// Anonymous must be refused, as a WP_Error carrying a 401/403 status.
		wp_set_current_user( 0 );
		$result = Helper::get_items_permissions_check();
		$this->assertInstanceOf( 'WP_Error', $result, 'An anonymous request must be refused.' );
		$this->assertSame( 'rest_cannot_view', $result->get_error_code() );
		$this->assertContains(
			$result->get_error_data()['status'] ?? 0,
			[ 401, 403 ],
			'The error must carry an authorization status code.'
		);

		// A subscriber lacks manage_options, so must also be refused.
		$subscriber = wp_insert_user(
			[
				'user_login' => 'srfm_perm_sub_' . wp_rand(),
				'user_pass'  => 'password',
				'user_email' => 'srfm_perm_sub_' . wp_rand() . '@example.com',
				'role'       => 'subscriber',
			]
		);
		if ( ! is_wp_error( $subscriber ) ) {
			wp_set_current_user( (int) $subscriber );
			$this->assertInstanceOf( 'WP_Error', Helper::get_items_permissions_check(), 'A subscriber must be refused.' );
		}

		// An administrator passes.
		$admin = wp_insert_user(
			[
				'user_login' => 'srfm_perm_admin_' . wp_rand(),
				'user_pass'  => 'password',
				'user_email' => 'srfm_perm_admin_' . wp_rand() . '@example.com',
				'role'       => 'administrator',
			]
		);
		if ( ! is_wp_error( $admin ) ) {
			wp_set_current_user( (int) $admin );
			$this->assertTrue( Helper::get_items_permissions_check(), 'An administrator must be allowed.' );
			wp_delete_user( (int) $admin );
		}

		if ( ! is_wp_error( $subscriber ) ) {
			wp_delete_user( (int) $subscriber );
		}
		wp_set_current_user( $original );
	}

	// ---------------------------------------------------------------
	// Caching plugin detection
	// ---------------------------------------------------------------

	/**
	 * Every plugin in the list must be detected, and its display name returned.
	 *
	 * A typo in any path means that plugin's users silently never see the setup
	 * advice, which is invisible without checking each one.
	 */
	public function test_get_active_caching_plugin() {
		$expected = [
			'litespeed-cache/litespeed-cache.php'                   => 'LiteSpeed Cache',
			'wp-rocket/wp-rocket.php'                               => 'WP Rocket',
			'w3-total-cache/w3-total-cache.php'                     => 'W3 Total Cache',
			'wp-super-cache/wp-cache.php'                           => 'WP Super Cache',
			'wp-fastest-cache/wpFastestCache.php'                   => 'WP Fastest Cache',
			'autoptimize/autoptimize.php'                           => 'Autoptimize',
			'sg-cachepress/sg-cachepress.php'                       => 'SiteGround Optimizer',
			'wp-optimize/wp-optimize.php'                           => 'WP-Optimize',
			'cache-enabler/cache-enabler.php'                       => 'Cache Enabler',
			'comet-cache/comet-cache.php'                           => 'Comet Cache',
			'hummingbird-performance/wp-hummingbird.php'            => 'Hummingbird',
			'breeze/breeze.php'                                     => 'Breeze',
			'nitropack/main.php'                                    => 'NitroPack',
			'swift-performance-lite/performance.php'                => 'Swift Performance Lite',
			'wp-cloudflare-page-cache/wp-cloudflare-page-cache.php' => 'Super Page Cache',
			'flying-press/flying-press.php'                         => 'FlyingPress',
			'redis-cache/redis-cache.php'                           => 'Redis Object Cache',
			'powered-cache/powered-cache.php'                       => 'Powered Cache',
			'docket-cache/docket-cache.php'                          => 'Docket Cache',
			'seraphinite-accelerator/plugin_root.php'               => 'Seraphinite Accelerator',
		];

		$this->assertCount( 20, $expected, 'The list is documented as the top 20.' );

		foreach ( $expected as $path => $name ) {
			$filter = static function () use ( $path ) {
				return [ $path ];
			};

			add_filter( 'pre_option_active_plugins', $filter );
			$detected = Helper::get_active_caching_plugin();
			remove_filter( 'pre_option_active_plugins', $filter );

			$this->assertSame( $name, $detected, $path . ' must be detected.' );
		}
	}

	/**
	 * Each plugin with a guide of its own must link to that guide.
	 *
	 * The point of the notice is advice the site owner can act on, and a page that
	 * names the plugin they actually run is the difference between following it and
	 * translating it. Asserted per plugin rather than as a count, so renaming a slug
	 * fails here instead of quietly serving the general page.
	 */
	public function test_get_caching_plugin_doc_url() {
		$expected = [
			'litespeed-cache/litespeed-cache.php' => 'https://sureforms.com/docs/how-to-set-up-sureforms-with-litespeed-cache/',
			'wp-rocket/wp-rocket.php'             => 'https://sureforms.com/docs/how-to-set-up-sureforms-with-wp-rocket/',
			'w3-total-cache/w3-total-cache.php'   => 'https://sureforms.com/docs/how-to-set-up-sureforms-with-w3-total-cache/',
			'wp-fastest-cache/wpFastestCache.php' => 'https://sureforms.com/docs/how-to-set-up-sureforms-with-wp-fastest-cache/',
			'sg-cachepress/sg-cachepress.php'     => 'https://sureforms.com/docs/how-to-set-up-sureforms-with-siteground-optimizer/',
			'autoptimize/autoptimize.php'         => 'https://sureforms.com/docs/how-to-set-up-sureforms-with-autoptimize/',
		];

		foreach ( $expected as $path => $url ) {
			$filter = static function () use ( $path ) {
				return [ $path ];
			};

			add_filter( 'pre_option_active_plugins', $filter );
			$detected = Helper::get_caching_plugin_doc_url();
			remove_filter( 'pre_option_active_plugins', $filter );

			// Asserted on the prefix, not the whole string: the URL carries UTM
			// parameters whose values depend on install attribution, and the claim
			// here is about which guide it points at.
			$this->assertStringStartsWith( $url, $detected, $path . ' must link to its own guide.' );
		}
	}

	/**
	 * A recognised plugin with no guide of its own, and a site with no caching
	 * plugin at all, both fall back to the general guide.
	 *
	 * Returning nothing would leave the notice with a Help Me Fix link pointing
	 * nowhere, which is worse than general advice.
	 */
	public function test_get_caching_plugin_doc_url_falls_back_to_the_general_guide() {
		$general = 'https://sureforms.com/docs/how-to-set-up-sureforms-with-caching-plugins/';

		// Recognised, but has no guide of its own.
		$filter = static function () {
			return [ 'breeze/breeze.php' ];
		};

		add_filter( 'pre_option_active_plugins', $filter );
		$detected = Helper::get_caching_plugin_doc_url();
		$name     = Helper::get_active_caching_plugin();
		remove_filter( 'pre_option_active_plugins', $filter );

		$this->assertStringStartsWith( $general, $detected, 'A plugin with no guide gets the general one.' );
		$this->assertSame( 'Breeze', $name, 'It is still detected by name.' );

		// No caching plugin at all.
		$none = static function () {
			return [ 'akismet/akismet.php' ];
		};

		add_filter( 'pre_option_active_plugins', $none );
		$detected = Helper::get_caching_plugin_doc_url();
		remove_filter( 'pre_option_active_plugins', $none );

		$this->assertStringStartsWith( $general, $detected, 'No caching plugin still yields a usable link.' );
	}

	/**
	 * A site with no caching plugin must produce nothing. Caching plugins are
	 * common but far from universal, and a false positive puts a permanent
	 * "your forms may be broken" card on a site that is fine.
	 */
	public function test_get_active_caching_plugin_returns_empty_without_one() {
		$filter = static function () {
			return [ 'akismet/akismet.php', 'hello.php' ];
		};

		add_filter( 'pre_option_active_plugins', $filter );
		$detected = Helper::get_active_caching_plugin();
		remove_filter( 'pre_option_active_plugins', $filter );

		$this->assertSame( '', $detected );
	}

    /**
     * Promotions show by default and are hidden only through the filter.
     */
    public function test_hide_promotions() {
        $this->assertFalse( Helper::hide_promotions(), 'Free never hides promotions on its own.' );

        add_filter( 'srfm_hide_promotions', '__return_true' );
        $this->assertTrue( Helper::hide_promotions() );
        remove_filter( 'srfm_hide_promotions', '__return_true' );

        $truthy = static function () {
            return 1;
        };
        add_filter( 'srfm_hide_promotions', $truthy );
        $this->assertTrue( Helper::hide_promotions(), 'A truthy filter value is cast to bool.' );
        remove_filter( 'srfm_hide_promotions', $truthy );
    }

    public function test_get_pro_tier_defaults_to_free_and_follows_the_filter() {
        if ( defined( 'SRFM_PRO_VER' ) ) {
            $this->markTestSkipped( 'Pro is loaded in this run.' );
        }
        $this->assertSame( 'free', Helper::get_pro_tier(), 'Without SureForms Pro the site is on the free plan.' );

        $tier = static fn() => 'pro';
        add_filter( 'srfm_pro_tier', $tier );
        $this->assertSame( 'pro', Helper::get_pro_tier() );
        remove_filter( 'srfm_pro_tier', $tier );

        $unknown = static fn() => 'enterprise';
        add_filter( 'srfm_pro_tier', $unknown );
        $this->assertSame( 'free', Helper::get_pro_tier(), 'An unknown tier is read as free.' );
        remove_filter( 'srfm_pro_tier', $unknown );
    }

    /**
     * Reading a counter reports its running total and never writes one.
     */
    public function test_peek_rate_counter() {
        $key       = 'srfm_peek_' . wp_rand();
        $transient = 'srfm_view_' . md5( $key );

        $this->assertSame( 0, Helper::peek_rate_counter( 'srfm_view_', $key ), 'An unopened window reads as zero.' );
        $this->assertFalse( get_transient( $transient ), 'Reading must not open a window.' );

        Helper::hit_rate_counter( 'srfm_view_', $key );
        Helper::hit_rate_counter( 'srfm_view_', $key );
        $this->assertSame( 2, Helper::peek_rate_counter( 'srfm_view_', $key ), 'Reads the running total.' );
        $this->assertSame( 2, Helper::peek_rate_counter( 'srfm_view_', $key ), 'Reading does not increment.' );

        delete_transient( $transient );
    }

    public function test_tier_from_product_maps_each_build_name() {
        $this->assertSame( 'business', Helper::tier_from_product( 'SureForms Business' ), 'The single 2.13.1 build is Business.' );
        $this->assertSame( 'pro', Helper::tier_from_product( 'SureForms Pro' ) );
        $this->assertSame( 'starter', Helper::tier_from_product( 'SureForms Starter' ) );
        $this->assertSame( 'starter', Helper::tier_from_product( '' ), 'No product name unlocks nothing beyond Starter.' );
        $this->assertSame( 'starter', Helper::tier_from_product( 'SureForms Enterprise' ), 'An unknown build unlocks nothing beyond Starter.' );
        $this->assertSame( 'starter', Helper::tier_from_product( null ) );
    }

    public function test_tier_rank_orders_the_plans() {
        $this->assertSame( 0, Helper::tier_rank( 'free' ) );
        $this->assertSame( 1, Helper::tier_rank( 'starter' ) );
        $this->assertSame( 2, Helper::tier_rank( 'pro' ) );
        $this->assertSame( 3, Helper::tier_rank( 'business' ) );
        $this->assertSame( 0, Helper::tier_rank( 'enterprise' ), 'Unknown tiers rank as free.' );
        $this->assertSame( 0, Helper::tier_rank( null ) );
    }

    public function test_has_tier_compares_with_the_site_plan() {
        $tier = static fn() => 'pro';
        add_filter( 'srfm_pro_tier', $tier );

        $this->assertTrue( Helper::has_tier( 'free' ) );
        $this->assertTrue( Helper::has_tier( 'starter' ) );
        $this->assertTrue( Helper::has_tier( 'pro' ) );
        $this->assertFalse( Helper::has_tier( 'business' ) );

        remove_filter( 'srfm_pro_tier', $tier );
    }


    /**
     * Another request saved a key after this one loaded the options: writing
     * a different key must not put back the stale copy (the #3371 race).
     */
    public function test_update_srfm_option_keeps_a_key_saved_by_another_request() {
        update_option( 'srfm_options', [ 'onboarding_completed' => 'no' ] );
        // This request's cached copy.
        $this->assertSame( 'no', Helper::get_srfm_option( 'onboarding_completed' ) );

        // Another request finishes setup, straight in the database, past this request's cache.
        global $wpdb;
        $wpdb->update(
            $wpdb->options,
            [ 'option_value' => maybe_serialize( [ 'onboarding_completed' => 'yes' ] ) ],
            [ 'option_name' => 'srfm_options' ]
        );

        Helper::update_srfm_option( 'pointer_popup_accepted', true );

        $saved = maybe_unserialize( $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'srfm_options'" ) );
        $this->assertSame( 'yes', $saved['onboarding_completed'], 'The other request\'s save survives.' );
        $this->assertTrue( $saved['pointer_popup_accepted'] );
    }

    /**
     * Each hit increments its own bucket; buckets never share a count.
     */
    public function test_hit_rate_counter() {
        $key = 'srfm_test_' . wp_rand();

        $this->assertSame( 1, Helper::hit_rate_counter( 'srfm_t1_', $key ), 'First hit opens the window at 1.' );
        $this->assertSame( 2, Helper::hit_rate_counter( 'srfm_t1_', $key ) );
        $this->assertSame( 3, Helper::hit_rate_counter( 'srfm_t1_', $key ) );

        $this->assertSame( 1, Helper::hit_rate_counter( 'srfm_t1_', $key . '_other' ), 'A different key starts its own count.' );
        $this->assertSame( 1, Helper::hit_rate_counter( 'srfm_t2_', $key ), 'A different prefix starts its own count.' );
    }

    /**
     * The window is fixed from the first hit: later hits never push its expiry out.
     */
    public function test_hit_rate_counter_keeps_a_fixed_window() {
        $key       = 'srfm_test_' . wp_rand();
        $transient = 'srfm_t3_' . md5( $key );

        Helper::hit_rate_counter( 'srfm_t3_', $key );

        // Pull the open window's expiry 30s closer; a sliding window would reset it.
        $expires = time() + 30;
        update_option( '_transient_timeout_' . $transient, $expires );

        Helper::hit_rate_counter( 'srfm_t3_', $key );

        $this->assertLessThanOrEqual( $expires, (int) get_option( '_transient_timeout_' . $transient ), 'A later hit must not extend the window.' );
    }

    /**
     * With a persistent object cache the counter is wp_cache_add() + wp_cache_incr().
     */
    public function test_hit_rate_counter_with_object_cache() {
        wp_using_ext_object_cache( true );

        try {
            $key = 'srfm_test_' . wp_rand();

            $this->assertSame( 1, Helper::hit_rate_counter( 'srfm_t4_', $key ) );
            $this->assertSame( 2, Helper::hit_rate_counter( 'srfm_t4_', $key ) );
            $this->assertFalse( get_transient( 'srfm_t4_' . md5( $key ) ), 'The cache path must not fall back to a transient.' );
        } finally {
            wp_using_ext_object_cache( false );
        }
    }

    /**
     * A concurrent holder of the bucket's lock means the hit is denied, never admitted
     * on a stale read.
     */
    public function test_hit_rate_counter_denies_while_bucket_is_locked() {
        $key  = 'srfm_test_' . wp_rand();
        $lock = substr( 'srfm_t5_' . md5( $key ), 0, 64 );

        // A second connection, so its lock is held by "another request" for the test's $wpdb.
        $other = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
        $other->suppress_errors( true );

        $this->assertSame( '1', (string) $other->get_var( $other->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ), 'Fixture: the second connection must hold the lock.' );

        try {
            $this->assertSame( PHP_INT_MAX, Helper::hit_rate_counter( 'srfm_t5_', $key ) );
        } finally {
            $other->query( $other->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
            $other->close();
        }

        $this->assertSame( 1, Helper::hit_rate_counter( 'srfm_t5_', $key ), 'Once released, the bucket counts normally and the denied hit was not stored.' );
    }

    /**
     * Helper::kses_post() keeps the content after a disallowed SVG and still sanitizes.
     * Edge cases and the save paths that use it are in test-kses-post.php.
     */
    public function test_kses_post() {
        $out = Helper::kses_post( '<p>Before</p><svg><path d="M0 0"></svg><p>After</p><script>x</script>' );

        $this->assertStringContainsString( '<p>After</p>', $out );
        $this->assertStringNotContainsString( '<svg', $out );
        $this->assertStringNotContainsString( '<script', $out );
        $this->assertSame( '', Helper::kses_post( null ) );
    }

    /**
     * Helper::admin_bar_icon() gives core's icon when it is registered and the
     * Dashicon span otherwise. The nodes that use it are in test-admin-bar-icons.php.
     */
    public function test_admin_bar_icon() {
        $fallback = Helper::admin_bar_icon( 'srfm-test/not-registered', 'dashicons-edit' );
        $this->assertFalse( $fallback['icon'] );
        $this->assertStringContainsString( 'ab-icon dashicons dashicons-edit', $fallback['prefix'] );

        if ( class_exists( '\WP_Icons_Registry' ) && \WP_Icons_Registry::get_instance()->is_registered( 'core-admin/pencil' ) ) {
            $this->assertSame(
                [
                    'icon'   => 'core-admin/pencil',
                    'prefix' => '',
                ],
                Helper::admin_bar_icon( 'core-admin/pencil', 'dashicons-edit' )
            );
        }
    }

    /**
     * A texturized title comes back as plain text, entities decoded.
     */
    public function test_plain_title() {
        $post = wp_insert_post(
            [
                'post_type'   => 'post',
                'post_status' => 'draft',
                'post_title'  => "Bob's Q&A",
            ]
        );

        $this->assertStringContainsString( '&#', get_the_title( $post ), 'WordPress encodes it.' );
        $this->assertSame( "Bob\u{2019}s Q&A", Helper::plain_title( $post ) );
        $this->assertSame( '', Helper::plain_title( 0 ), 'No post, no title.' );

        wp_delete_post( $post, true );
    }

}
