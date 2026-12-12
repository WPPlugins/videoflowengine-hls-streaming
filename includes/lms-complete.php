<?php
/**
 * Marks the LMS lesson complete when a viewer finishes its video (LearnPress for now).
 * Listens to `vfhls_video_completed` (see player-options.php). Turn off with:
 *   add_filter('vfhls_auto_complete_lesson', '__return_false');
 */
if (!defined('ABSPATH')) exit;

/** Lesson ids (LearnPress) whose content uses this video's player shortcode. */
function vfhls_lessons_using_video($video_id) {
    global $wpdb;
    $video_id = (int) $video_id;
    if ($video_id < 1) return array();
    $like = '%' . $wpdb->esc_like('[vfhls_player') . '%';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type = 'lp_lesson' AND post_status = 'publish' AND post_content LIKE %s",
        $like
    ));
    $ids = array();
    foreach ((array) $rows as $r) {
        if (preg_match('/\[vfhls_player[^\]]*\bid=["\']?' . $video_id . '["\']?[\s\]]/', $r->post_content)) $ids[] = (int) $r->ID;
    }
    return $ids;
}

add_action('vfhls_video_completed', function ($user_id, $video_id) {
    if (!function_exists('learn_press_get_user') || !apply_filters('vfhls_auto_complete_lesson', true, $user_id, $video_id)) return;
    $user = learn_press_get_user($user_id);
    if (!$user) return;
    foreach (vfhls_lessons_using_video($video_id) as $lesson_id) {
        $course_id = (int) \LP_Course_DB::getInstance()->get_course_by_item_id($lesson_id);
        if ($course_id) $user->complete_lesson($lesson_id, $course_id); // returns a WP_Error when not enrolled or already done; nothing to do then
    }
}, 10, 2);
