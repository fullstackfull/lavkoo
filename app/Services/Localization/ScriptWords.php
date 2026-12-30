<?php

namespace App\Services\Localization;

/** The sentences the scripts of the panels and the shop say by themselves, in the language of the page: scripts ask with inTheirWords('…'). */
final class ScriptWords
{
    private const KEYS = [
        'Invalid date range!' => 'script_word_invalid_date_range',
        'An unexpected error occurred.' => 'script_word_unexpected_error',
        'An unexpected error occurred' => 'script_word_unexpected_error',
        'An unexpected error' => 'script_word_unexpected_error',
        'An unknown error occurred.' => 'script_word_unexpected_error',
        'An unexpected error occurred. Please try again.' => 'script_word_unexpected_error_try_again',
        'An error occurred. Please try again.' => 'script_word_unexpected_error_try_again',
        'Something_went_wrong' => 'script_word_unexpected_error_try_again',
        'Something went wrong!' => 'script_word_unexpected_error_try_again',
        'Product name is required' => 'script_word_product_name_required',
        'Product name is required to generate description' => 'script_word_product_name_required',
        'Product description is required' => 'script_word_product_description_required',
        'Generating' => 'script_word_generating',
        'I have read it' => 'i_have_read_it',
        'The assistant wrote this. Read it before it is saved: it may be wrong about the product.' => 'the_assistant_wrote_this_read_it_before_it_is_saved',
        'These words promise that a product heals:' => 'these_words_promise_that_a_product_heals',
        'Upload & Analyze Image' => 'script_word_upload_and_analyze_image',
        'Please select an image first' => 'script_word_select_an_image_first',
        'An unexpected error occurred during image analysis.' => 'script_word_image_analysis_failed',
        'Please enter some keywords.' => 'script_word_enter_keywords',
        'Please enter a keyword or prompt first' => 'script_word_enter_keywords',
        'Generate Product Title' => 'script_word_generate_product_title',
        'Generating product title' => 'script_word_generating',
        'Failed to generate titles. Please try again.' => 'script_word_titles_not_generated',
        'Failed to generate product titles.' => 'script_word_titles_not_generated',
        'Failed to generate shipping charge and return policy.' => 'script_word_unexpected_error_try_again',
        'Failed to generate SEO information.' => 'script_word_unexpected_error_try_again',
        'Blog title is required' => 'script_word_blog_title_required',
        'Blog title is required to generate description' => 'script_word_blog_title_required',
        'Blog description is required' => 'script_word_blog_description_required',
        'Generate Blog Title' => 'script_word_generate_blog_title',
        'Use' => 'script_word_use',
        'Update' => 'script_word_update',
        'Submit' => 'script_word_submit',
        'Please select a valid image file.' => 'script_word_select_a_valid_image',
        'Only PDF, MP3 and MP4 files are allowed' => 'script_word_only_these_preview_files',
        'Please Select Payment method' => 'script_word_select_a_payment_method',
        'Sending...' => 'script_word_sending',
        'Send Test OTP' => 'script_word_send_test_code',
        'Order ID copied successfully!' => 'script_word_order_number_copied',
        'Unable to copy. Clipboard requires HTTPS or localhost.' => 'script_word_not_copied',
        'File size is too large. Please select a smaller file.' => 'script_word_file_too_large',
        'Re-generate' => 'script_word_write_it_again',
        'Generate Product Description' => 'Generate_Product',
        'AI Assistant' => 'AI_Assistant',
        'The file is larger than' => 'script_word_file_larger_than',
        'Only these kinds of files are allowed:' => 'script_word_only_these_kinds',
        'Click to view the file' => 'script_word_look_into_the_file',
        'Click to upload' => 'choose_a_picture',
        'or drag and drop' => 'or_drop_it_here',
        'Remove the picture' => 'remove_the_picture',
        'Generate Blog' => 'Generate_Blog',
        'No titles generated.' => 'script_word_titles_not_generated',
        'Only pictures of these kinds are taken:' => 'script_word_only_these_kinds',
        'What is to be seen there?' => 'what_is_to_be_seen_there',
        'The address of the film on YouTube' => 'the_address_of_the_film_on_youtube',
        'This is no address of a film on YouTube.' => 'this_is_no_address_of_a_film_on_youtube',
        'Put it in' => 'put_it_in',
        'Cancel' => 'Cancel',
        'Heading' => 'heading',
        'Plain text' => 'plain_text',
        'More tools' => 'more_tools',
        'Fewer tools' => 'fewer_tools',
        'Undo' => 'undo',
        'Tick what you want to order first.' => 'script_word_tick_what_you_want_first',
        'Choose how you want to pay first.' => 'script_word_choose_how_you_pay_first',
        'Agree to the terms first.' => 'script_word_agree_to_the_terms_first',
        'Failed to delete the category.' => 'script_word_category_not_deleted',
    ];

    /** @return array<string, string> the sentence written in the script, and what the page says */
    public static function all(): array
    {
        return array_map(static fn (string $key): string => translate($key), self::KEYS);
    }
}
